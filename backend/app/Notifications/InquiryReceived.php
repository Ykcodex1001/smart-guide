<?php

namespace App\Notifications;

use App\Models\PurchaseInquiry;
use Illuminate\Notifications\Notification;

/**
 * Sent to a merchant when a customer submits a purchase inquiry.
 * Stored in the database (in-app); an FCM push channel can be added here.
 */
class InquiryReceived extends Notification
{
    public function __construct(public PurchaseInquiry $inquiry) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'inquiry_received',
            'inquiry_id' => $this->inquiry->id,
            'customer_name' => $this->inquiry->customer->full_name,
            'total_price' => (float) $this->inquiry->total_price,
            'products_count' => $this->inquiry->items->sum('quantity'),
        ];
    }
}
