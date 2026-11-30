<?php

namespace App\Notifications;

use App\Models\SecurityFlag;
use Illuminate\Notifications\Notification;

class SecurityFlagNotification extends Notification
{
    public function __construct(private SecurityFlag $flag) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'flag_id' => $this->flag->id,
            'severity' => $this->flag->severity,
            'evidence' => $this->flag->evidence,
        ];
    }
}
