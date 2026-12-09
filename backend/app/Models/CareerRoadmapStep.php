<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CareerRoadmapStep extends Model
{
    protected $table = 'career_roadmap_steps';

    public function careerRoadmap(): BelongsTo
    {
        return $this->belongsTo(CareerRoadmap::class, 'career_roadmap_id');
    }

    public function careerArticle(): BelongsTo
    {
        return $this->belongsTo(CareerArticle::class, 'career_article_id');
    }
}
