<?php

namespace App\Services;

use App\Events\MailNotificationSent;
use App\Jobs\SendMailNotificationJob;
use App\Models\Profile;
use App\Models\User;
use App\Notifications\CcMailNotification;
use App\Repositories\UserRepository;
use App\Support\MailRecipients;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use RuntimeException;
use Throwable;

/**
 * Luồng mail chung: xác định địa chỉ nhận, queue và gửi notification.
 * MAIL_MAILER=msgraph → Microsoft Graph API (Office 365); ngược lại → Laravel Mail (smtp/log/…).
 */
class MailService
{
    private const GRAPH_TOKEN_CACHE_KEY = 'mail:msgraph_access_token';

    public const LOGO_PATH = 'images/email/logo-bateco-white.png';

    private const LOGO_CID = 'bateco-logo';

    public function __construct(
        private readonly UserRepository $userRepository,
    ) {}

    /**
     * Email nhận thông báo: profiles.email trước;
     * nội bộ không có thì Bravo (có user + email nhân viên).
     */
    public function resolveRecipient(User $user): ?string
    {
        $profileEmail = trim((string) ($user->profile?->email ?? ''));
        if ($profileEmail !== '') {
            return $profileEmail;
        }

        if ($user->type !== 'internal') {
            return null;
        }

        $username = trim((string) $user->username);
        if ($username === '' || ! $this->userRepository->bravoUsernameExists($username)) {
            return null;
        }

        return $this->userRepository->bravoResolveEmployeeEmail($username);
    }

    public function resolveRecipientByUserId(int $userId): ?string
    {
        if ($userId <= 0) {
            return null;
        }

        $client = app(\App\Services\AuthIdentityClient::class);
        $email = trim((string) ($client->call('recipient_email', ['user_id' => $userId]) ?? ''));
        if ($email !== '') {
            return $email;
        }

        // Auth may lack the email (or read another Bravo); fall back to this app's Bravo like RBAC does.
        $username = trim((string) ($client->call('username_by_id', ['id' => $userId]) ?? ''));
        $email = $username === '' ? '' : trim((string) ($this->userRepository->bravoInternalProfile($username)['email'] ?? ''));

        return $email !== '' ? $email : null;
    }

    /**
     * @return list<string>
     */
    public function resolveCcExcludingToUser(int $ccUserId, int $toUserId): array
    {
        if ($ccUserId <= 0 || $ccUserId === $toUserId) {
            return [];
        }

        $email = $this->resolveRecipientByUserId($ccUserId);

        return $email === null ? [] : [$email];
    }

    /**
     * @param  string|list<string>  $to
     * @param  string|list<string>  $cc
     * @param  array<string, mixed>  $logContext
     */
    public function queue(
        string|array $to,
        Notification $notification,
        string $logKey = 'mail_notification_failed',
        array $logContext = [],
        string|array $cc = [],
    ): void {
        $recipients = MailRecipients::normalize($to, $cc);
        if ($recipients['to'] === []) {
            return;
        }

        try {
            SendMailNotificationJob::dispatch(
                $recipients['to'],
                $notification,
                $logKey,
                $logContext,
                $recipients['cc'],
            );
        } catch (Throwable $e) {
            Log::error('mail_job_dispatch_failed', array_merge($logContext, [
                'to' => $recipients['to'],
                'cc' => $recipients['cc'],
                'notification' => $notification::class,
                'log_key' => $logKey,
                'error' => $e->getMessage(),
            ]));

            throw $e;
        }
    }

    /**
     * @param  string|list<string>  $to
     * @param  string|list<string>  $cc
     * @param  array<string, mixed>  $logContext
     */
    public function send(
        string|array $to,
        Notification $notification,
        string|array $cc = [],
        array $logContext = [],
    ): void {
        $recipients = MailRecipients::normalize($to, $cc);
        if ($recipients['to'] === []) {
            return;
        }

        if ($this->usesMicrosoftGraph()) {
            $this->sendViaMicrosoftGraph($recipients['to'], $recipients['cc'], $notification);
        } else {
            $this->sendViaLaravel($recipients['to'], $recipients['cc'], $notification);
        }

        try {
            event(new MailNotificationSent(
                $recipients['to'],
                $recipients['cc'],
                $notification,
                $logContext,
            ));
        } catch (Throwable $e) {
            Log::error('mail_notification_event_failed', array_merge($logContext, [
                'to' => $recipients['to'],
                'cc' => $recipients['cc'],
                'notification' => $notification::class,
                'error' => $e->getMessage(),
            ]));
        }
    }

    private function usesMicrosoftGraph(): bool
    {
        return config('mail.default') === 'msgraph';
    }

    /**
     * @param  list<string>  $to
     * @param  list<string>  $cc
     */
    private function sendViaLaravel(array $to, array $cc, Notification $notification): void
    {
        $route = count($to) === 1 ? $to[0] : $to;
        $notifiable = NotificationFacade::route('mail', $route);

        $notifiable->notify($cc === []
            ? $notification
            : new CcMailNotification($notification, $cc));
    }

    /**
     * @param  list<string>  $to
     * @param  list<string>  $cc
     */
    private function sendViaMicrosoftGraph(array $to, array $cc, Notification $notification): void
    {
        $fromEmail = trim((string) config('mail.graph.from_email'));
        if ($fromEmail === '') {
            throw new RuntimeException('MS_GRAPH_FROM_EMAIL (or MAIL_FROM_ADDRESS) is required.');
        }

        $content = $this->resolveMailContent($notification, $to[0]);
        $token = $this->graphAccessToken();

        $graphBase = rtrim((string) config('mail.graph.graph_url'), '/');
        $url = $graphBase.'/users/'.rawurlencode($fromEmail).'/sendMail';

        $bodyHtml = $content['html'];
        $bodyText = $content['text'];
        $useHtml = $bodyHtml !== '';

        $graphMessage = [
            'subject' => $content['subject'],
            'body' => [
                'contentType' => $useHtml ? 'HTML' : 'Text',
                'content' => $useHtml ? $bodyHtml : $bodyText,
            ],
            'from' => [
                'emailAddress' => ['address' => $fromEmail],
            ],
            'toRecipients' => array_map(
                static fn (string $email): array => ['emailAddress' => ['address' => $email]],
                $to,
            ),
        ];

        if ($content['logo_path'] !== null) {
            // Inline CID attachment: Outlook desktop/Gmail block data: URI images.
            $graphMessage['attachments'] = [[
                '@odata.type' => '#microsoft.graph.fileAttachment',
                'name' => basename($content['logo_path']),
                'contentType' => 'image/png',
                'contentBytes' => base64_encode((string) file_get_contents($content['logo_path'])),
                'contentId' => self::LOGO_CID,
                'isInline' => true,
            ]];
        }

        foreach ($content['raw_attachments'] as $attachment) {
            $graphMessage['attachments'][] = [
                '@odata.type' => '#microsoft.graph.fileAttachment',
                'name' => $attachment['name'],
                'contentType' => $attachment['options']['mime'] ?? 'application/octet-stream',
                'contentBytes' => base64_encode($attachment['data']),
            ];
        }

        if ($cc !== []) {
            $graphMessage['ccRecipients'] = array_map(
                static fn (string $email): array => ['emailAddress' => ['address' => $email]],
                $cc,
            );
        }

        $response = Http::withToken($token)
            ->acceptJson()
            ->timeout((int) config('mail.graph.timeout', 60))
            ->post($url, [
                'message' => $graphMessage,
                'saveToSentItems' => (bool) config('mail.graph.save_to_sent_items', true),
            ]);

        if ($response->status() === 401) {
            Cache::forget(self::GRAPH_TOKEN_CACHE_KEY);
        }

        if (! $response->successful() && $response->status() !== 202) {
            throw new RuntimeException(
                'Microsoft Graph sendMail failed (HTTP '.$response->status().'): '.$response->body(),
            );
        }
    }

    private function graphAccessToken(): string
    {
        $cached = Cache::get(self::GRAPH_TOKEN_CACHE_KEY);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $tenantId = trim((string) config('mail.graph.tenant_id'));
        $clientId = trim((string) config('mail.graph.client_id'));
        $clientSecret = (string) config('mail.graph.client_secret');

        if ($tenantId === '' || $clientId === '' || $clientSecret === '') {
            throw new RuntimeException(
                'Microsoft Graph mail is not configured. Set MS_GRAPH_TENANT_ID, MS_GRAPH_CLIENT_ID, and MS_GRAPH_CLIENT_SECRET.',
            );
        }

        $response = Http::asForm()
            ->timeout((int) config('mail.graph.timeout', 60))
            ->post("https://login.microsoftonline.com/{$tenantId}/oauth2/v2.0/token", [
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
                'scope' => 'https://graph.microsoft.com/.default',
                'grant_type' => 'client_credentials',
            ]);

        if (! $response->successful()) {
            throw new RuntimeException(
                'Failed to obtain Microsoft Graph access token: '.$response->body(),
            );
        }

        /** @var array<string, mixed> $data */
        $data = $response->json();
        $token = (string) ($data['access_token'] ?? '');
        if ($token === '') {
            throw new RuntimeException('Microsoft Graph token response did not include access_token.');
        }

        $expiresIn = max(60, (int) ($data['expires_in'] ?? 3600));
        Cache::put(self::GRAPH_TOKEN_CACHE_KEY, $token, now()->addSeconds($expiresIn - 120));

        return $token;
    }

    /**
     * @return array{subject: string, html: string, text: string, logo_path: string|null, raw_attachments: list<array{data: string, name: string, options: array}>}
     */
    private function resolveMailContent(Notification $notification, string $email): array
    {
        $notifiable = NotificationFacade::route('mail', $email);
        $message = $notification->toMail($notifiable);

        if (! $message instanceof MailMessage) {
            throw new RuntimeException('Only MailMessage notifications are supported for Microsoft Graph.');
        }

        $subject = (string) ($message->subject ?? '');
        $data = $message->data();
        $logoPath = public_path(self::LOGO_PATH);
        $logoPath = is_file($logoPath) ? $logoPath : null;
        if ($logoPath !== null) {
            $data['logoCid'] = self::LOGO_CID;
        }

        if (is_array($message->view)) {
            $html = view($message->view['html'] ?? '', $data)->render();
            $text = isset($message->view['text'])
                ? view($message->view['text'], $data)->render()
                : '';
        } elseif (is_string($message->view)) {
            $html = view($message->view, $data)->render();
            $text = '';
        } else {
            $html = (string) $message->render();
            $text = '';
        }

        return [
            'subject' => $subject,
            'html' => $html,
            'text' => $text,
            'logo_path' => $logoPath,
            'raw_attachments' => $message->rawAttachments,
        ];
    }
}
