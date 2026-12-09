<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Rubric extends Model
{
    protected $table = 'rubrics';

    public function rubricCriteria(): HasMany
    {
        return $this->hasMany(RubricCriterion::class, 'rubric_id')->orderBy('position');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class, 'rubric_id');
    }
}
