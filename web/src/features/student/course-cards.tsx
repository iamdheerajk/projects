"use client";

import Link from "next/link";
import { ArrowRight, BookOpen } from "lucide-react";
import { Card, ProgressBar } from "@/components/ui/data";
import { links, price, type Course, type Enrollment } from "./data";

export function CourseCards({ courses }: { courses: Course[] }) {
  return (
    <div className="student-card-grid">
      {courses.map((course) => (
        <Card key={course.id} className="student-course-card">
          <BookOpen size={20} aria-hidden />
          <h3>
            <Link href={links.course(course.slug)}>{course.title}</Link>
          </h3>
          <p className="ui-hint">
            {course.difficulty} ·{" "}
            {course.duration_minutes ? `${course.duration_minutes} min · ` : ""}
            {price(course)}
          </p>
          <p>{course.summary}</p>
          <Link className="inline-cta" href={links.course(course.slug)}>
            View course <ArrowRight size={16} aria-hidden />
          </Link>
        </Card>
      ))}
    </div>
  );
}

export function EnrollmentCard({ item }: { item: Enrollment }) {
  const progress = item.progress;
  return (
    <Card className="content-stack">
      <h3>{item.title}</h3>
      <p className="ui-hint">{item.summary}</p>
      {progress.total > 0 && (
        <ProgressBar
          label={`${progress.completed} of ${progress.total} lessons complete`}
          value={Math.round((100 * progress.completed) / progress.total)}
        />
      )}
      {!item.has_access ? (
        <p>
          Access is unavailable.{" "}
          <Link className="text-link" href="/contact/">
            Contact support
          </Link>
        </p>
      ) : (
        progress.resume_lesson_id && (
          <Link
            className="inline-cta"
            href={links.lesson(progress.resume_lesson_id)}
          >
            {item.status === "completed"
              ? "Review course"
              : progress.started
                ? "Continue learning"
                : "Start learning"}
            <ArrowRight size={16} aria-hidden />
          </Link>
        )
      )}
    </Card>
  );
}
