<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EntitlementEvent extends Model
{
    protected $table = 'entitlement_events';

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
        ];
    }

    public function courseEntitlement(): BelongsTo
    {
        return $this->belongsTo(CourseEntitlement::class, 'course_entitlement_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
