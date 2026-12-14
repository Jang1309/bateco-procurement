<?php

namespace Tests\Unit\Mail;

use App\Events\MailNotificationSent;
use App\Jobs\SendMailNotificationJob;
use App\Notifications\CcMailNotification;
use App\Repositories\UserRepository;
use App\Services\MailService;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Mockery;
use Tests\Support\TestMailNotification;
use Tests\TestCase;

class MailServiceTest extends TestCase
{
    private MailService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new MailService(Mockery::mock(UserRepository::class));
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_queue_accepts_legacy_string_to(): void
    {
        \Illuminate\Support\Facades\Queue::fake();

        $this->service->queue('a@company.com', new TestMailNotification);

        \Illuminate\Support\Facades\Queue::assertPushed(SendMailNotificationJob::class, function (SendMailNotificationJob $job): bool {
            return $job->to === ['a@company.com'] && $job->cc === [];
        });
    }

    public function test_queue_accepts_multiple_to_and_cc(): void
    {
        \Illuminate\Support\Facades\Queue::fake();

        $this->service->queue(
            ['a@company.com', 'b@company.com'],
            new TestMailNotification,
            'mail_notification_failed',
            [],
            ['c@company.com'],
        );

        \Illuminate\Support\Facades\Queue::assertPushed(SendMailNotificationJob::class, function (SendMailNotificationJob $job): bool {
            return $job->to === ['a@company.com', 'b@company.com']
                && $job->cc === ['c@company.com'];
        });
    }

    public function test_queue_does_not_dispatch_when_to_is_invalid(): void
    {
        \Illuminate\Support\Facades\Queue::fake();

        $this->service->queue('not-an-email', new TestMailNotification);

        \Illuminate\Support\Facades\Queue::assertNothingPushed();
    }

    public function test_graph_payload_includes_to_and_cc_recipients_and_attachment(): void
    {
        Event::fake();
        config([
            'mail.default' => 'msgraph',
            'mail.graph.from_email' => 'from@company.com',
            'mail.graph.tenant_id' => 'tenant',
            'mail.graph.client_id' => 'client',
            'mail.graph.client_secret' => 'secret',
            'mail.graph.graph_url' => 'https://graph.microsoft.com/v1.0',
        ]);

        Http::fake([
            'https://login.microsoftonline.com/*' => Http::response([
                'access_token' => 'token',
                'expires_in' => 3600,
            ], 200),
            'https://graph.microsoft.com/*' => Http::response('', 202),
        ]);

        $this->service->send(
            ['a@company.com', 'b@company.com'],
            new class extends TestMailNotification
            {
                public function toMail(object $notifiable): \Illuminate\Notifications\Messages\MailMessage
                {
                    return parent::toMail($notifiable)->attachData("\x00\xff", 'quote.xlsx', ['mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
                }
            },
            ['c@company.com'],
        );

        Http::assertSent(function ($request): bool {
            if (! str_contains((string) $request->url(), '/sendMail')) {
                return false;
            }

            $payload = $request->data();
            $to = $payload['message']['toRecipients'] ?? [];
            $cc = $payload['message']['ccRecipients'] ?? [];

            $attachment = collect($payload['message']['attachments'])->firstWhere('name', 'quote.xlsx');
            $this->assertSame('#microsoft.graph.fileAttachment', $attachment['@odata.type']);
            $this->assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $attachment['contentType']);
            $this->assertSame("\x00\xff", base64_decode($attachment['contentBytes'], true));

            return ($to[0]['emailAddress']['address'] ?? null) === 'a@company.com'
                && ($to[1]['emailAddress']['address'] ?? null) === 'b@company.com'
                && ($cc[0]['emailAddress']['address'] ?? null) === 'c@company.com';
        });

        Event::assertDispatched(MailNotificationSent::class);
    }

    public function test_laravel_fallback_sends_to_and_cc(): void
    {
        Event::fake();
        NotificationFacade::fake();
        config(['mail.default' => 'array']);

        $this->service->send('a@company.com', new TestMailNotification, ['c@company.com']);

        NotificationFacade::assertSentOnDemand(
            CcMailNotification::class,
            function (CcMailNotification $notification, array $channels, object $notifiable): bool {
                $routes = $notifiable->routes['mail'] ?? null;
                if ($routes !== 'a@company.com') {
                    return false;
                }

                $message = $notification->toMail($notifiable);
                $cc = collect($message->cc ?? [])->map(fn ($entry) => is_array($entry) ? ($entry[0] ?? '') : $entry);

                return $cc->contains('c@company.com');
            },
        );
        Event::assertDispatched(MailNotificationSent::class);
    }

    public function test_laravel_fallback_empty_cc_keeps_legacy_to_string(): void
    {
        Event::fake();
        NotificationFacade::fake();
        config(['mail.default' => 'array']);

        $this->service->send('a@company.com', new TestMailNotification);

        NotificationFacade::assertSentOnDemand(
            TestMailNotification::class,
            function (TestMailNotification $notification, array $channels, object $notifiable): bool {
                $routes = $notifiable->routes['mail'] ?? null;
                $message = $notification->toMail($notifiable);

                return $routes === 'a@company.com' && ($message->cc ?? []) === [];
            },
        );
    }

    public function test_graph_failed_send_does_not_dispatch_sent_event(): void
    {
        Event::fake();
        config([
            'mail.default' => 'msgraph',
            'mail.graph.from_email' => 'from@company.com',
            'mail.graph.tenant_id' => 'tenant',
            'mail.graph.client_id' => 'client',
            'mail.graph.client_secret' => 'secret',
            'mail.graph.graph_url' => 'https://graph.microsoft.com/v1.0',
        ]);

        Http::fake([
            'https://login.microsoftonline.com/*' => Http::response([
                'access_token' => 'token',
                'expires_in' => 3600,
            ], 200),
            'https://graph.microsoft.com/*' => Http::response('fail', 500),
        ]);

        $this->expectException(\RuntimeException::class);
        try {
            $this->service->send('a@company.com', new TestMailNotification, ['c@company.com']);
        } finally {
            Event::assertNotDispatched(MailNotificationSent::class);
        }
    }

    public function test_resolve_cc_excluding_to_user_skips_same_user(): void
    {
        $repo = Mockery::mock(UserRepository::class);
        $service = new MailService($repo);

        $this->assertSame([], $service->resolveCcExcludingToUser(5, 5));
        $this->assertSame([], $service->resolveCcExcludingToUser(0, 5));
    }
}
