<?php

namespace App\Policies;

use App\Models\Course;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CoursePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('portal.admin') || $user->can('portal.instructor');
    }

    public function update(User $user, Course $course): bool
    {
        return $user->can('portal.admin') || ($user->can('portal.instructor') &&
            DB::table('course_instructors')->where('course_id', $course->id)->where('instructor_id', $user->id)->exists());
    }
}
