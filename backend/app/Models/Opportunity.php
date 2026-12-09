<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Opportunity extends Model
{
    protected $table = 'opportunities';

    protected function casts(): array
    {
        return [
            'deadline' => 'datetime',
        ];
    }

    public function internship(): HasOne
    {
        return $this->hasOne(Internship::class, 'opportunity_id');
    }

    public function careerBookmarks(): HasMany
    {
        return $this->hasMany(CareerBookmark::class, 'opportunity_id');
    }
}
