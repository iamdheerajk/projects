<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CareerRoadmap extends Model
{
    protected $table = 'career_roadmaps';

    public function careerRoadmapSteps(): HasMany
    {
        return $this->hasMany(CareerRoadmapStep::class, 'career_roadmap_id');
    }
}
