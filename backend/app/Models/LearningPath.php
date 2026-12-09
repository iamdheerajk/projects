<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LearningPath extends Model
{
    protected $table = 'learning_paths';

    public function learningPathCourses(): HasMany
    {
        return $this->hasMany(LearningPathCourse::class, 'learning_path_id');
    }
}
