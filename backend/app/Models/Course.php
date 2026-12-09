<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Course extends Model
{
    protected $table = 'courses';

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'price' => 'decimal:2',
            'certificate_eligible' => 'boolean',
        ];
    }

    public function courseCategories(): HasMany
    {
        return $this->hasMany(CourseCategory::class, 'course_id');
    }

    public function courseInstructors(): HasMany
    {
        return $this->hasMany(CourseInstructor::class, 'course_id');
    }

    public function modules(): HasMany
    {
        return $this->hasMany(Module::class, 'course_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class, 'course_id');
    }

    public function courseEntitlements(): HasMany
    {
        return $this->hasMany(CourseEntitlement::class, 'course_id');
    }

    public function learningPathCourses(): HasMany
    {
        return $this->hasMany(LearningPathCourse::class, 'course_id');
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class, 'course_id');
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class, 'course_id');
    }
}
