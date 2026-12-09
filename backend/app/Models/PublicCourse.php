<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PublicCourse extends Model
{
    protected $primaryKey = 'slug';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['slug', 'content', 'published', 'position'];

    protected function casts(): array
    {
        return ['content' => 'array', 'published' => 'boolean'];
    }
}
