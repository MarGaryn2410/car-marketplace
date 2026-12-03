<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ConfirmAccountDeletion extends Notification
{
    public function __construct(public string $url) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Confirm account deletion')
            ->line('You requested to permanently delete your marketplace account.')
            ->line('This link expires in 30 minutes. Opening it does not delete your account.')
            ->action('Review account deletion', $this->url)
            ->line('If you did not request this, ignore this email.');
    }
}
