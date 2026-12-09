<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Skill extends Model
{
    protected $table = 'skills';

    public function projectSkills(): HasMany
    {
        return $this->hasMany(ProjectSkill::class, 'skill_id');
    }

    public function skillEvidence(): HasMany
    {
        return $this->hasMany(SkillEvidence::class, 'skill_id');
    }
}
