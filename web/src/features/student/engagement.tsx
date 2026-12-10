"use client";

import Link from "next/link";
import { ArrowRight, Award, CheckCircle2, Target } from "lucide-react";
import { useState } from "react";
import { Button } from "@/components/ui/controls";
import { Card, ProgressBar } from "@/components/ui/data";
import {
  failure,
  links,
  QueryState,
  useStudent,
  useStudentMutation,
} from "./data";

export type Mission = {
  kind: "lesson" | "quiz" | "practical" | "assignment" | "minutes";
  title: string;
  lesson_id: number | null;
  done: boolean;
};

type Day = {
  date: string;
  label: string;
  outcomes: number;
  minutes: number;
  lessons: number;
  quizzes: number;
  submitted: number;
  approved: number;
};

type Recovery =
  | { kind: "goal"; title: string; minutes: number }
  | {
      kind: "revision";
      title: string;
      lesson_id: number;
      assignment_id: number;
    }
  | {
      kind: "resume" | "short" | "mentor";
      title: string;
      lesson_id: number;
    };

export type EngagementSummary = {
  xp: number;
  weekly: { target: number; done: number; starts_on: string; ends_on: string };
  badges: { slug: string; title: string; awarded_at: string }[];
};

const stateCopy = {
  not_enrolled: ["Ready to learn", "Choose a course to get a daily mission."],
  newly_enrolled: [
    "Getting started",
    "Choose one small task to begin your course.",
  ],
  active: [
    "Learning underway",
    "Pick up your next task whenever you’re ready.",
  ],
  learning_regularly: [
    "Learning regularly",
    "You’ve made progress on several days this week.",
  ],
  falling_behind: [
    "A lighter step might help",
    "If your plans have changed, try a shorter task or adjust your goal.",
  ],
  inactive: [
    "Come back when you’re ready",
    "Your work is saved. Pick up where you left off or start with a short task.",
  ],
  returning_learner: [
    "Welcome back",
    "Build on your latest activity at a pace that suits you.",
  ],
  course_completed: [
    "Course completed",
    "Review your milestones or explore what you’d like to learn next.",
  ],
};

type Engagement = EngagementSummary & {
  state: keyof typeof stateCopy;
  streak: { current: number; longest: number };
  today: string;
  timezone: string;
  mission: Mission | null;
  calendar: Day[];
  recovery: Recovery[];
  settings: { daily_minutes: number; reminders: boolean };
  rules: {
    new_days: number;
    falling_behind_days: number;
    inactive_days: number;
    regular_days: number;
    returning_days: number;
    study_minutes: number;
  };
  totals: Record<
    | "lesson"
    | "quiz"
    | "assignment"
    | "practical"
    | "accepted_work"
    | "skill"
    | "course",
    number
  >;
  milestones: { kind: "course" | "skill"; title: string; date: string }[];
};

const dateFormat = new Intl.DateTimeFormat(undefined, {
  month: "short",
  day: "numeric",
  timeZone: "UTC",
});

function formatDay(date: string) {
  return dateFormat.format(new Date(date));
}

export function DailyMission({ mission }: { mission: Mission | null }) {
  return (
    <>
      <h2 className="staff-actions">
        <Target size={20} aria-hidden /> Today’s mission
      </h2>
      {mission ? (
        <>
          <p>{mission.title}</p>
          {mission.done ? (
            <p className="staff-actions">
              <CheckCircle2 size={17} aria-hidden /> Completed today
            </p>
          ) : mission.lesson_id ? (
            <Link className="inline-cta" href={links.lesson(mission.lesson_id)}>
              Open suggested lesson <ArrowRight size={16} aria-hidden />
            </Link>
          ) : null}
        </>
      ) : (
        <p>
          There’s no mission right now. New missions appear when you have
          coursework available.
        </p>
      )}
    </>
  );
}

function Calendar({
  days,
  today,
  timezone,
}: {
  days: Day[];
  today: string;
  timezone: string;
}) {
  const [selected, setSelected] = useState(today);
  const current =
    days.find((day) => day.date === selected) ?? days[days.length - 1];
  return (
    <Card className="content-stack">
      <div>
        <h2>Learning calendar</h2>
        <p className="ui-hint">
          Last 30 days · {timezone}. Select a day to see what you worked on.
        </p>
      </div>
      <div
        className="engagement-calendar"
        role="group"
        aria-label="Learning calendar days"
      >
        {days.map((day) => (
          <button
            key={day.date}
            type="button"
            aria-current={day.date === today ? "date" : undefined}
            aria-pressed={day.date === current.date}
            aria-label={`${day.label}, ${formatDay(day.date)}, ${day.outcomes} outcomes, ${day.minutes} study minutes`}
            data-outcomes={day.outcomes > 0 ? true : undefined}
            data-study={day.minutes > 0 ? true : undefined}
            onClick={() => setSelected(day.date)}
          >
            <span>{day.label}</span>
            <strong>{Number(day.date.slice(-2))}</strong>
            <span aria-hidden="true">
              {day.outcomes
                ? `${day.outcomes} ✓`
                : day.minutes
                  ? `${day.minutes}m`
                  : "·"}
            </span>
          </button>
        ))}
      </div>
      <p className="ui-hint" role="status">
        <strong>
          {current.label}, {formatDay(current.date)}
        </strong>
        {" · "}
        {current.minutes} min studied · {current.lessons} lessons completed ·{" "}
        {current.quizzes} quizzes passed · {current.submitted} submissions ·{" "}
        {current.approved} work approvals
      </p>
    </Card>
  );
}

function Goals({ data }: { data: Engagement }) {
  const save = useStudentMutation<{ saved: boolean }>();

  return (
    <Card className="content-stack" id="goals">
      <h2>Goals and reminders</h2>
      <form
        className="content-stack"
        key={`${data.settings.daily_minutes}:${data.weekly.target}:${data.settings.reminders}`}
        onSubmit={(event) => {
          event.preventDefault();
          const values = new FormData(event.currentTarget);
          save.mutate({
            path: "engagement/preferences",
            values: {
              daily_minutes: Number(values.get("daily")),
              weekly_outcomes: Number(values.get("weekly")),
              reminders: values.has("reminders"),
            },
          });
        }}
      >
        <div className="staff-grid">
          <label className="ui-field">
            <span>Daily study minutes</span>
            <input
              className="ui-input"
              type="number"
              name="daily"
              required
              min={5}
              max={240}
              defaultValue={data.settings.daily_minutes}
            />
          </label>
          <label className="ui-field">
            <span>Weekly learning outcomes</span>
            <input
              className="ui-input"
              type="number"
              name="weekly"
              required
              min={1}
              max={20}
              defaultValue={data.weekly.target}
            />
          </label>
        </div>
        <label className="staff-actions">
          <input
            type="checkbox"
            name="reminders"
            defaultChecked={data.settings.reminders}
          />
          Send me an in-app reminder after a break from learning
        </label>
        <p className="ui-hint">
          One reminder per break, at least two weeks apart. You can turn
          reminders off anytime.
        </p>
        <div>
          <Button type="submit" disabled={save.isPending}>
            Save preferences
          </Button>
        </div>
        {save.isSuccess && (
          <p className="ui-hint" role="status">
            Preferences saved.
          </p>
        )}
        {save.error && (
          <p className="ui-field-error" role="alert">
            {failure(save.error)}
          </p>
        )}
      </form>
    </Card>
  );
}

function RecoveryActions({ data }: { data: Engagement }) {
  const update = useStudentMutation<{ saved: boolean }>();
  const [title, body] = stateCopy[data.state];
  return (
    <Card className="content-stack">
      <div>
        <h2>{title}</h2>
        <p>{body}</p>
      </div>
      {data.recovery.length > 0 && (
        <ul className="student-list">
          {data.recovery.map((action) => (
            <li key={action.kind}>
              {action.kind === "goal" ? (
                <Button
                  variant="secondary"
                  disabled={update.isPending}
                  onClick={() =>
                    update.mutate({
                      path: "engagement/preferences",
                      values: { daily_minutes: action.minutes },
                    })
                  }
                >
                  {action.title}
                </Button>
              ) : (
                <Link
                  className="inline-cta"
                  href={
                    links.lesson(action.lesson_id) +
                    (action.kind === "mentor"
                      ? "#mentor-support"
                      : action.kind === "revision"
                        ? `#assignment-${action.assignment_id}`
                        : "")
                  }
                >
                  {action.title} <ArrowRight size={16} aria-hidden />
                </Link>
              )}
            </li>
          ))}
        </ul>
      )}
      {update.isSuccess && (
        <p className="ui-hint" role="status">
          Daily goal updated.
        </p>
      )}
      {update.error && (
        <p className="ui-field-error" role="alert">
          {failure(update.error)}
        </p>
      )}
      {(data.state === "not_enrolled" || data.state === "course_completed") && (
        <Link className="inline-cta" href={links.explore}>
          Explore courses <ArrowRight size={16} aria-hidden />
        </Link>
      )}
      <details className="learning-disclosure">
        <summary>How this suggestion is chosen</summary>
        <div className="content-stack">
          <p>
            Suggestions use your enrollment, verified learning outcomes, and
            days with at least {data.rules.study_minutes} minutes of recorded
            study. We look for regular learning across {data.rules.regular_days}{" "}
            days in the last seven.
          </p>
          <p>
            After{" "}
            {Math.min(
              data.rules.inactive_days - 1,
              data.rules.falling_behind_days,
            )}{" "}
            quiet days we suggest a lighter step. After{" "}
            {data.rules.inactive_days} quiet days we offer help restarting. When
            you return after a break, we show recovery options for{" "}
            {data.rules.returning_days} days.
          </p>
        </div>
      </details>
    </Card>
  );
}

export function LearningProgress() {
  const query = useStudent<Engagement>("engagement", "", true);
  const data = query.error ? undefined : query.data;
  return (
    <div className="student-stack">
      <header>
        <h1 className="page-title">Learning progress</h1>
        <p className="ui-hint">
          See what you’ve accomplished and choose your next step.
        </p>
      </header>
      <QueryState
        pending={query.isPending}
        error={query.error}
        retry={() => void query.refetch()}
      />
      {data && (
        <>
          <div className="staff-grid">
            <Card className="content-stack">
              <DailyMission mission={data.mission} />
            </Card>
            <Card className="content-stack">
              <h2>Weekly goal</h2>
              <ProgressBar
                label={`${data.weekly.done} of ${data.weekly.target} outcomes`}
                value={Math.min(
                  100,
                  Math.round((100 * data.weekly.done) / data.weekly.target),
                )}
              />
              <p className="ui-hint">
                {formatDay(data.weekly.starts_on)}–
                {formatDay(data.weekly.ends_on)} · Lessons, passed quizzes and
                first submissions count.
              </p>
            </Card>
          </div>
          <dl className="engagement-scoreboard">
            <div>
              <dt>Learning XP</dt>
              <dd>{data.xp}</dd>
            </div>
            <div>
              <dt>Current streak</dt>
              <dd>
                {data.streak.current}{" "}
                {data.streak.current === 1 ? "day" : "days"}
              </dd>
            </div>
            <div>
              <dt>Longest streak</dt>
              <dd>
                {data.streak.longest}{" "}
                {data.streak.longest === 1 ? "day" : "days"}
              </dd>
            </div>
          </dl>
          <Calendar
            days={data.calendar}
            today={data.today}
            timezone={data.timezone}
          />
          <div className="staff-grid">
            <Card className="content-stack">
              <h2 className="staff-actions">
                <Award size={20} aria-hidden /> Badges and milestones
              </h2>
              {data.badges.length ? (
                <ul className="engagement-badges">
                  {data.badges.map((badge) => (
                    <li key={badge.slug}>{badge.title}</li>
                  ))}
                </ul>
              ) : (
                <p className="ui-hint">
                  Your first badge appears when you complete a learning outcome.
                </p>
              )}
              {data.milestones.length > 0 && (
                <ul className="student-list">
                  {data.milestones.map((milestone, index) => (
                    <li
                      key={`${milestone.kind}-${milestone.title}-${milestone.date}-${index}`}
                    >
                      <strong>{milestone.title}</strong>
                      <p className="ui-hint">
                        {milestone.kind === "skill"
                          ? "Skill verified"
                          : "Course completed"}{" "}
                        · {formatDay(milestone.date)}
                      </p>
                    </li>
                  ))}
                </ul>
              )}
            </Card>
            <Card className="content-stack">
              <h2>All-time outcomes</h2>
              <dl className="engagement-outcomes">
                <div>
                  <dt>Lessons completed</dt>
                  <dd>{data.totals.lesson}</dd>
                </div>
                <div>
                  <dt>Quizzes passed</dt>
                  <dd>{data.totals.quiz}</dd>
                </div>
                <div>
                  <dt>Assignments submitted</dt>
                  <dd>{data.totals.assignment}</dd>
                </div>
                <div>
                  <dt>Practical challenges submitted</dt>
                  <dd>{data.totals.practical}</dd>
                </div>
                <div>
                  <dt>Work approved or graded</dt>
                  <dd>{data.totals.accepted_work}</dd>
                </div>
                <div>
                  <dt>Skills verified</dt>
                  <dd>{data.totals.skill}</dd>
                </div>
                <div>
                  <dt>Courses completed</dt>
                  <dd>{data.totals.course}</dd>
                </div>
              </dl>
            </Card>
          </div>
          <RecoveryActions data={data} />
          <Goals data={data} />
        </>
      )}
    </div>
  );
}
