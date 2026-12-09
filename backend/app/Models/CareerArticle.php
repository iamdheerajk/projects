<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CareerArticle extends Model
{
    protected $table = 'career_content';

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function reel(): HasOne
    {
        return $this->hasOne(Reel::class, 'career_article_id');
    }

    public function careerRoadmapSteps(): HasMany
    {
        return $this->hasMany(CareerRoadmapStep::class, 'career_article_id');
    }

    public function careerContentBookmarks(): HasMany
    {
        return $this->hasMany(CareerContentBookmark::class, 'career_article_id');
    }
}
