<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Campaign extends Model
{
    protected $table = 'campaigns';

    public function deliveryLogs(): HasMany
    {
        return $this->hasMany(DeliveryLog::class, 'campaign_id');
    }
}
