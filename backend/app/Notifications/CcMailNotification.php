<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CcMailNotification extends Notification
{
    /**
     * @param  list<string>  $cc
     */
    public function __construct(
        private readonly Notification $inner,
        private readonly array $cc,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = $this->inner->toMail($notifiable);
        foreach ($this->cc as $address) {
            $message->cc($address);
        }

        return $message;
    }
}
