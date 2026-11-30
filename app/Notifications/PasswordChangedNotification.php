<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Security notice after the account holder changes their own password.
 * It never contains the password, a token or a link that changes the account.
 */
class PasswordChangedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [30, 120];

    public function __construct(public string $changedAt)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('IQAMS: Your password was changed')
            ->markdown('emails.account.password-changed', [
                'user' => $notifiable,
                'changedAt' => $this->changedAt,
                'forgotUrl' => route('password.request'),
                'loginUrl' => route('login'),
            ]);
    }
}
