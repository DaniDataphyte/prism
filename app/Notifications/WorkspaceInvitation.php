<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WorkspaceInvitation extends Notification
{
    public function __construct(public readonly string $url, public readonly int $expiresInMinutes) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your PRISM workspace invitation')
            ->greeting('Hello '.$notifiable->name.',')
            ->line('A PRISM administrator has invited you to access your assigned projects.')
            ->action('Set your password', $this->url)
            ->line("This link expires in {$this->expiresInMinutes} minutes. If it expires, ask your administrator to resend the invitation.");
    }
}
