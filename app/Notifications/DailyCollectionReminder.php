<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/** Internal in-app reminder only. SMS / WhatsApp integrations are disabled by design. */
class DailyCollectionReminder extends Notification
{
    public function __construct(public int $todayPending, public int $overdueTotal, public int $overdueLoans) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Collections reminder',
            'message' => 'Today pending: '.inr($this->todayPending).' · Overdue: '.inr($this->overdueTotal).' ('.$this->overdueLoans.' loans)',
            'url' => route('collections.calendar'),
        ];
    }
}
