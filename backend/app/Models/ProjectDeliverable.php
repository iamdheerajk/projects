<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectDeliverable extends Model
{
    protected $table = 'project_deliverables';

    public function projectTask(): BelongsTo
    {
        return $this->belongsTo(ProjectTask::class, 'project_task_id');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(ProjectMember::class, 'submitter_id');
    }

    public function projectReviews(): HasMany
    {
        return $this->hasMany(ProjectReview::class, 'project_deliverable_id');
    }
}
