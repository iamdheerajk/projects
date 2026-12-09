<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RubricCriterion extends Model
{
    protected $table = 'rubric_criteria';

    protected function casts(): array
    {
        return [
            'max_score' => 'decimal:2',
        ];
    }

    public function rubric(): BelongsTo
    {
        return $this->belongsTo(Rubric::class, 'rubric_id');
    }

    public function reviewScores(): HasMany
    {
        return $this->hasMany(ReviewScore::class, 'rubric_criterion_id');
    }
}
