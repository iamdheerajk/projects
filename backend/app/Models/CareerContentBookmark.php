<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CareerContentBookmark extends Model
{
    protected $table = 'career_content_bookmarks';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function careerArticle(): BelongsTo
    {
        return $this->belongsTo(CareerArticle::class, 'career_article_id');
    }
}
