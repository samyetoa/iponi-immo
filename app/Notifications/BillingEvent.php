<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/** An in-app notification (the bell): something happened to an invoice, a payment, a subscription or a shop issue. */
class BillingEvent extends Notification
{
    /**
     * @param  string  $kind  invoice | reminder | payment | lease | issue
     * @param  string  $tone  red | orange | green
     * @param  string|null  $ref  identifies the thing it is about, so it can be recorded only once
     */
    public function __construct(public string $kind, public string $title, public string $detail, public string $tone, public ?string $ref = null) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, string|null> */
    public function toArray(object $notifiable): array
    {
        return ['kind' => $this->kind, 'title' => $this->title, 'detail' => $this->detail, 'tone' => $this->tone, 'ref' => $this->ref];
    }
}
