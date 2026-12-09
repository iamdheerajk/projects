<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    protected $table = 'projects';

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function projectSkills(): HasMany
    {
        return $this->hasMany(ProjectSkill::class, 'project_id');
    }

    public function projectApplications(): HasMany
    {
        return $this->hasMany(ProjectApplication::class, 'project_id');
    }

    public function projectTeams(): HasMany
    {
        return $this->hasMany(ProjectTeam::class, 'project_id');
    }

    public function projectPayments(): HasMany
    {
        return $this->hasMany(ProjectPayment::class, 'project_id');
    }

    public function projectDisputes(): HasMany
    {
        return $this->hasMany(ProjectDispute::class, 'project_id');
    }
}
