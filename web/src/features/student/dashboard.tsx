"use client";

import Link from "next/link";
import { ArrowRight, Flame } from "lucide-react";
import { BarChart, Card, ProgressBar } from "@/components/ui/data";
import { StudentAnnouncements } from "./announcements";
import { CourseCards } from "./course-cards";
import {
  DailyMission,
  type EngagementSummary,
  type Mission,
} from "./engagement";
import {
  dateTime,
  links,
  QueryState,
  useStudent,
  type Course,
  type Enrollment,
  type Row,
} from "./data";

type Dashboard = {
  learning_totals: { enrolled: number; completed: number };
  name: string;
  next: Enrollment | null;
  mission: Mission | null;
  engagement: EngagementSummary;
  daily_goal_minutes: number | null;
  activity: {
    today_minutes: number;
    streak: number;
    timezone: string;
    week: { date: string; label: string; value: number }[];
  };
  deadlines: Row[];
  recommended: Course[];
  skills: Row[];
  projects: Row[];
  career: Row[];
  achievements: { title: string; description?: string }[];
};

function Snippets({
  title,
  rows,
  href,
  link,
  empty,
}: {
  title: string;
  rows: Row[];
  href: string;
  link: string;
  empty: string;
}) {
  return (
    <Card className="content-stack">
      <h2>{title}</h2>
      {rows.length ? (
        <ul className="student-list">
          {rows.map((row) => (
            <li key={row.id}>
              <strong>{row.title}</strong>
              {row.due_at && (
                <p className="ui-hint">Due {dateTime(row.due_at)}</p>
              )}
              {row.description && <p className="ui-hint">{row.description}</p>}
            </li>
          ))}
        </ul>
      ) : (
        <p className="ui-hint">{empty}</p>
      )}
      <Link className="inline-cta" href={href}>
        {link}
        <ArrowRight size={16} aria-hidden />
      </Link>
    </Card>
  );
}

export function StudentDashboard() {
  const query = useStudent<Dashboard>("dashboard");
  const data = query.error ? undefined : query.data;
  return (
    <div className="student-stack">
      <h1 className="page-title">
        {data ? `Welcome, ${data.name}` : "Student dashboard"}
      </h1>
      <QueryState
        pending={query.isPending}
        error={query.error}
        retry={() => void query.refetch()}
      />
      {data && (
        <>
          <section className="next-learning content-stack">
            <h2>{data.next ? data.next.title : "Find your next course"}</h2>
            <p>
              {data.next
                ? data.next.summary
                : "Explore the catalogue and choose a course you want to work on."}
            </p>
            {data.next && (
              <ProgressBar
                label={`${data.next.progress.completed} of ${data.next.progress.total} lessons complete`}
                value={Math.round(
                  (100 * data.next.progress.completed) /
                    data.next.progress.total,
                )}
              />
            )}
            <Link
              className="ui-button ui-button--primary"
              href={
                data.next?.progress.resume_lesson_id
                  ? links.lesson(data.next.progress.resume_lesson_id)
                  : links.explore
              }
            >
              {data.next
                ? data.next.progress.started
                  ? "Continue learning"
                  : "Start learning"
                : "Explore courses"}{" "}
              <ArrowRight size={17} aria-hidden />
            </Link>
          </section>
          <StudentAnnouncements />
          <div className="staff-actions">
            <strong>
              {data.learning_totals.completed} of{" "}
              {data.learning_totals.enrolled} enrolled courses completed
            </strong>
            <Link href={links.library} className="text-link">
              My Learning
            </Link>
          </div>
          <div className="student-card-grid">
            <Card className="content-stack">
              <DailyMission mission={data.mission} />
              <Link className="text-link" href={links.progress}>
                Learning progress
              </Link>
            </Card>
            <Card className="content-stack">
              <h2>Daily goal</h2>
              {data.daily_goal_minutes ? (
                <ProgressBar
                  label={`${data.activity.today_minutes} min of ${data.daily_goal_minutes} min`}
                  value={Math.min(
                    100,
                    Math.round(
                      (100 * data.activity.today_minutes) /
                        data.daily_goal_minutes,
                    ),
                  )}
                />
              ) : (
                <>
                  <p>{data.activity.today_minutes} minutes studied today.</p>
                  <Link href="/student/progress/#goals" className="text-link">
                    Set a daily goal
                  </Link>
                </>
              )}
            </Card>
            <Card className="content-stack">
              <h2 className="staff-actions">
                <Flame size={20} aria-hidden /> Learning streak
              </h2>
              <p>
                <strong>{data.activity.streak}</strong>{" "}
                {data.activity.streak === 1 ? "day" : "days"}
              </p>
              <p className="ui-hint">
                Consecutive days with a recorded learning outcome.
              </p>
              <p className="ui-hint">
                {data.engagement.xp} learning XP · {data.engagement.weekly.done}
                /{data.engagement.weekly.target} weekly outcomes
              </p>
            </Card>
          </div>
          <div className="staff-grid">
            <Card className="content-stack">
              <BarChart
                title="Weekly activity"
                unit="minutes"
                values={data.activity.week}
              />
              <p className="ui-hint">
                Study minutes in {data.activity.timezone}
              </p>
            </Card>
            <Snippets
              title="Upcoming deadlines"
              rows={data.deadlines}
              href="/student/assignments/"
              link="Open assignments"
              empty="No upcoming assignment deadlines."
            />
          </div>
          <section className="content-stack">
            <h2 className="student-section-title">Recommended courses</h2>
            {data.recommended.length ? (
              <CourseCards courses={data.recommended} />
            ) : (
              <p>No further recommendations right now.</p>
            )}
          </section>
          <div className="staff-grid">
            <Snippets
              title="Skill development"
              rows={data.skills}
              href="/student/skills/"
              link="My skills"
              empty="Skill evidence you earn will appear here."
            />
            <Snippets
              title="Project opportunities"
              rows={data.projects}
              href="/student/projects/"
              link="Explore projects"
              empty="No open projects right now."
            />
            <Snippets
              title="Career updates"
              rows={data.career}
              href="/student/career/"
              link="Career Studio"
              empty="No published career updates yet."
            />
            <Card className="content-stack">
              <h2>Recent achievements</h2>
              {data.achievements.length || data.engagement.badges.length ? (
                <ul className="student-list">
                  {data.engagement.badges.map((badge) => (
                    <li key={badge.slug}>
                      <strong>{badge.title}</strong>
                    </li>
                  ))}
                  {data.achievements.map((item, index) => (
                    <li key={index}>
                      <strong>{item.title}</strong>
                      <p>{item.description}</p>
                    </li>
                  ))}
                </ul>
              ) : (
                <p className="ui-hint">No achievements earned yet.</p>
              )}
            </Card>
          </div>
        </>
      )}
    </div>
  );
}
