<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReviewScore extends Model
{
    protected $table = 'review_scores';

    protected function casts(): array
    {
        return [
            'score' => 'decimal:2',
        ];
    }

    public function submissionReview(): BelongsTo
    {
        return $this->belongsTo(SubmissionReview::class, 'submission_review_id');
    }

    public function rubricCriterion(): BelongsTo
    {
        return $this->belongsTo(RubricCriterion::class, 'rubric_criterion_id');
    }
}
