<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VideoAsset extends Model
{
    protected $table = 'video_assets';

    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class, 'video_asset_id');
    }

    public function reels(): HasMany
    {
        return $this->hasMany(Reel::class, 'video_asset_id');
    }
}
