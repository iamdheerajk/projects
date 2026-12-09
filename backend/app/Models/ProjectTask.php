<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectTask extends Model
{
    protected $table = 'project_tasks';

    protected function casts(): array
    {
        return [
            'due_at' => 'datetime',
        ];
    }

    public function projectTeam(): BelongsTo
    {
        return $this->belongsTo(ProjectTeam::class, 'project_team_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(ProjectMember::class, 'assignee_id');
    }

    public function projectDeliverables(): HasMany
    {
        return $this->hasMany(ProjectDeliverable::class, 'project_task_id');
    }
}
