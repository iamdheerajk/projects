<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentWebhookEvent extends Model
{
    protected $table = 'payment_webhook_events';

    protected function casts(): array
    {
        return [
            'processed_at' => 'datetime',
        ];
    }
}
