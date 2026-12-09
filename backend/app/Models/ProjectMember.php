<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectMember extends Model
{
    protected $table = 'project_members';

    public function projectTeam(): BelongsTo
    {
        return $this->belongsTo(ProjectTeam::class, 'project_team_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function projectTasks(): HasMany
    {
        return $this->hasMany(ProjectTask::class, 'assignee_id');
    }

    public function projectDeliverables(): HasMany
    {
        return $this->hasMany(ProjectDeliverable::class, 'submitter_id');
    }
}
