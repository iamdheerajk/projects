<?php

namespace App\Services\Automation;

use App\Events\AutomationOccurred;
use App\Models\User;
use App\Services\StudentLearning;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class Collector
{
    public function __construct(
        private Audience $audience,
        private StudentLearning $learning,
    ) {}

    public function collect(bool $engagementOnly = false): void
    {
        $enabled = DB::table('automation_scenarios')->where('enabled', true)->pluck('key')->all();
        $this->audience->query('enrolled')->select('users.*')->chunkById(100, function ($students) use ($enabled, $engagementOnly): void {
            foreach ($students as $student) {
                $this->activity($student);
                if (! $engagementOnly) {
                    $this->learningReminders($student, $enabled);
                }
            }
        });
        if (! $engagementOnly && in_array('mentor_escalation', $enabled, true)) {
            DB::table('support_tickets')->whereNotNull('lesson_id')->where('status', 'open')
                ->where('created_at', '<=', now()->subHours(config('automation.mentor_hours')))
                ->select(['id', 'assignee_id'])->chunkById(100, function ($tickets): void {
                    foreach ($tickets as $ticket) {
                        event(new AutomationOccurred('mentor.escalation_due', (string) $ticket->id, $ticket->assignee_id, ['ticket_id' => $ticket->id]));
                    }
                });
        }
    }

    private function activity(User $student): void
    {
        DB::transaction(function () use ($student): void {
            User::query()->lockForUpdate()->findOrFail($student->id);
            $enrolled = $this->learning->activeEnrollments($student->id)->min('enrollments.enrolled_at');
            if (! $enrolled) {
                return;
            }
            $inactive = $this->audience->isInactive($student, $enrolled);
            $previous = DB::table('automation_student_states')->where('user_id', $student->id)->first();
            if ($inactive === (bool) $previous?->inactive) {
                return;
            }
            $sequence = ($previous->sequence ?? 0) + 1;
            DB::table('automation_student_states')->updateOrInsert(['user_id' => $student->id], compact('inactive', 'sequence'));
            event(new AutomationOccurred($inactive ? 'student.inactive' : 'student.returned', "$student->id:$sequence", $student->id, ['sequence' => $sequence]));
        }, attempts: 3);
    }

    private function learningReminders(User $student, array $enabled): void
    {
        $active = $this->learning->activeEnrollments($student->id);
        if (in_array('first_lesson', $enabled, true)) {
            (clone $active)->where('enrollments.enrolled_at', '<=', now()->subHours(config('automation.first_lesson_hours')))
                ->whereNotExists(fn ($q) => $q->from('lesson_progress')->whereColumn('lesson_progress.enrollment_id', 'enrollments.id'))
                ->select(['enrollments.id', 'enrollments.course_id'])->chunkById(100, function ($enrollments) use ($student): void {
                    foreach ($enrollments as $row) {
                        event(new AutomationOccurred('lesson.first_reminder', (string) $row->id, $student->id, ['course_id' => $row->course_id, 'enrollment_id' => $row->id]));
                    }
                }, 'enrollments.id', 'id');
        }
        $local = now($student->profile?->timezone ?? 'UTC');
        if (in_array('weekly_progress', $enabled, true) && $local->isMonday()) {
            event(new AutomationOccurred('student.weekly_progress', "{$student->id}:{$local->toDateString()}", $student->id));
        }
        $active->join('modules', 'modules.course_id', '=', 'courses.id')->join('lessons', 'lessons.module_id', '=', 'modules.id')
            ->join('assignments', 'assignments.lesson_id', '=', 'lessons.id')->where('assignments.due_at', '>', now())
            ->where('assignments.due_at', '<=', now()->addHours(config('automation.deadline_hours')))
            ->whereNotExists(fn ($q) => $q->from('submissions')->whereColumn('submissions.enrollment_id', 'enrollments.id')
                ->whereColumn('submissions.assignment_id', 'assignments.id')->whereNotNull('submitted_at'))
            ->select(['assignments.id', 'assignments.due_at', 'courses.id as course_id', 'enrollments.id as enrollment_id'])
            ->chunkById(100, function ($assignments) use ($student): void {
                foreach ($assignments as $row) {
                    event(new AutomationOccurred('assignment.deadline_approaching', "{$row->enrollment_id}:{$row->id}:".Carbon::parse($row->due_at)->timestamp,
                        $student->id, ['course_id' => $row->course_id, 'enrollment_id' => $row->enrollment_id, 'assignment_id' => $row->id, 'due_at' => $row->due_at]));
                }
            }, 'assignments.id', 'id');
    }
}
