<?php

namespace App\Services\Automation;

final class Scenarios
{
    public const CHANNELS = ['in_app', 'email', 'whatsapp', 'web_push', 'mobile_push'];

    public const SEGMENTS = ['students', 'enrolled', 'inactive', 'project_skills'];

    // Stable identifiers with conservative defaults. The existing in-app recovery reminder remains opted-in.
    public const DEFINITIONS = [
        'welcome' => ['student.verified', 'Welcome to F5 Academy', 'Explore your student dashboard and choose a course to get started.'],
        'enrollment' => ['course.enrolled', 'Your course is ready', 'Open My Learning to find your course and start when you are ready.'],
        'first_lesson' => ['lesson.first_reminder', 'Ready for your first lesson?', 'Open My Learning and choose a small step to begin.'],
        'inactivity' => ['student.inactive', 'Pick up where you left off', 'When you’re ready, open Learning progress for a next step, a shorter task, or help from a mentor.'],
        'weekly_progress' => ['student.weekly_progress', 'Your weekly learning recap', 'Open Learning progress to review your completed work and choose your next step.'],
        'deadline' => ['assignment.deadline_approaching', 'An assignment is due soon', 'Check Assignments for the deadline and submission instructions.'],
        'mentor_escalation' => ['mentor.escalation_due', 'A learner is waiting for help', 'Open the mentor inbox to review an unanswered request.'],
        'course_completion' => ['course.completed', 'You completed a course', 'Visit Learning progress to see what you accomplished.'],
        'certificate' => ['certificate.issued', 'Your certificate is available', 'Open Certificates in your student workspace to view it.'],
        'career_guide' => ['career.guide.published', 'A new career guide is available', 'Open Career Studio to read the guide.'],
        'career_opportunity' => ['career.opportunity.published', 'A new career opportunity is available', 'Open Career Studio to review the opportunity.'],
        'career_roadmap' => ['career.roadmap.published', 'A new career roadmap is available', 'Open Career Studio to explore the roadmap.'],
        'career_reel' => ['career.content.published', 'A new career reel is available', 'Visit Career Studio to explore the latest reel.'],
        'project_opportunity' => ['project.published', 'A project matches your verified skills', 'Open Projects to review the opportunity and its requirements.'],
        'internship' => ['internship.published', 'A new internship opportunity is available', 'Visit Career Studio to review the opportunity and its requirements.'],
        'marketing' => ['campaign.requested', 'News from F5 Academy', 'Visit F5 Academy to see the latest updates.'],
    ];

    public static function purpose(string $scenario): string
    {
        return match ($scenario) {
            'marketing', 'career_reel', 'career_guide', 'career_opportunity', 'career_roadmap', 'project_opportunity', 'internship' => 'marketing',
            'inactivity', 'first_lesson', 'weekly_progress', 'deadline' => 'learning_recovery',
            default => 'academy_updates',
        };
    }
}
