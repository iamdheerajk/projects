"use client";

import Link from "next/link";
import { useQueryClient } from "@tanstack/react-query";
import { useEffect, useRef, useState, type FormEvent } from "react";
import { Button, Dropdown, Field } from "@/components/ui/controls";
import { Card } from "@/components/ui/data";
import {
  failure,
  links,
  QueryState,
  useStudent,
  useStudentMutation,
  type Enrollment,
} from "@/features/student/data";

type Session = {
  id: number;
  revision: number;
  goal: string | null;
  lesson_id: number | null;
  remaining_seconds: number;
  target_seconds: number;
  focus_seconds: number;
  paused: boolean;
};
type Focus = {
  session: Session | null;
  summary: Session | null;
  server_time: string;
};
type Plan = {
  next: Enrollment | null;
  daily_goal_minutes: number | null;
  activity: { today_minutes: number };
  mission: { title: string; done: boolean } | null;
};

function clock(seconds: number) {
  return `${Math.floor(seconds / 60)
    .toString()
    .padStart(2, "0")}:${(seconds % 60).toString().padStart(2, "0")}`;
}

export function FocusTimer({ lessonId }: { lessonId?: number }) {
  const query = useStudent<Focus>("focus");
  const client = useQueryClient();
  const plan = useStudent<Plan>("dashboard");
  const mutation = useStudentMutation<Focus>();
  const [preset, setPreset] = useState("25");
  const [now, setNow] = useState(0);
  const [breakEnd, setBreakEnd] = useState(0);
  const startKey = useRef<string>(null);
  const refresh = useRef<number>(null);
  useEffect(() => {
    const tick = () => setNow(Date.now());
    const interval = window.setInterval(tick, 1000);
    return () => clearInterval(interval);
  }, []);
  const data = query.data;
  const updated = query.dataUpdatedAt;
  const session = data?.session;
  const remaining = session
    ? Math.max(
        0,
        session.remaining_seconds -
          (!session.paused && now
            ? Math.max(0, Math.floor((now - updated) / 1000))
            : 0),
      )
    : 0;
  const refetch = query.refetch;
  useEffect(() => {
    if (
      session &&
      !session.paused &&
      remaining === 0 &&
      refresh.current !== updated
    ) {
      refresh.current = updated;
      void refetch();
    }
  }, [session, remaining, updated, refetch]);

  function start(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const values = new FormData(event.currentTarget);
    startKey.current ??= crypto.randomUUID();
    mutation.mutate(
      {
        path: "focus",
        values: {
          action: "start",
          client_key: startKey.current,
          minutes:
            preset === "custom"
              ? Number(values.get("minutes"))
              : Number(preset),
          goal: values.get("goal"),
          ...(lessonId ? { lesson_id: lessonId } : {}),
        },
      },
      {
        onSuccess: (next) => {
          client.setQueryData(["student", "focus", ""], next);
          startKey.current = null;
          setBreakEnd(0);
        },
      },
    );
  }

  function change(action: string, current: Session) {
    mutation.mutate(
      {
        path: "focus",
        values: { action, id: current.id, revision: current.revision },
      },
      {
        onSuccess: (next) =>
          client.setQueryData(["student", "focus", ""], next),
        onError: () => void refetch(),
      },
    );
  }

  return (
    <div className="content-stack">
      {!lessonId && <h1 className="page-title">Focus Zone</h1>}
      <QueryState
        pending={query.isPending}
        error={query.error}
        retry={() => void refetch()}
      />
      {data && (
        <Card className="content-stack">
          <h2>
            {session ? session.goal || "Focus session" : "Set a study goal"}
          </h2>
          {session ? (
            <>
              <p className="student-clock" aria-label="Time remaining">
                {clock(remaining)}
              </p>
              <p>{session.paused ? "Session paused" : "Focus time"}</p>
              <div className="staff-actions">
                <Button
                  disabled={mutation.isPending || remaining === 0}
                  onClick={() =>
                    change(session.paused ? "resume" : "pause", session)
                  }
                >
                  {session.paused ? "Resume timer" : "Pause timer"}
                </Button>
                <Button
                  variant="secondary"
                  disabled={mutation.isPending}
                  onClick={() => change("stop", session)}
                >
                  Finish session
                </Button>
              </div>
            </>
          ) : (
            <form className="content-stack" onSubmit={start}>
              <div className="learning-form-fields">
                <Dropdown
                  label="Focus duration"
                  id="focus-time"
                  value={preset}
                  onChange={(event) => setPreset(event.target.value)}
                >
                  <option value="25">25 minutes</option>
                  <option value="50">50 minutes</option>
                  <option value="custom">Custom duration</option>
                </Dropdown>
                {preset === "custom" && (
                  <Field
                    id="focus-custom"
                    name="minutes"
                    label="Minutes"
                    type="number"
                    min={1}
                    max={120}
                    defaultValue={30}
                    required
                  />
                )}
                <Field
                  id="focus-goal"
                  name="goal"
                  label="What will you work on? (optional)"
                  maxLength={180}
                />
              </div>
              <div>
                <Button type="submit" disabled={mutation.isPending}>
                  Start focus session
                </Button>
              </div>
            </form>
          )}
          {mutation.error && (
            <p role="alert" className="ui-field-error">
              {failure(mutation.error)}
            </p>
          )}
        </Card>
      )}
      {!session && data?.summary && (
        <Card className="content-stack">
          <h2>Session summary</h2>
          {data.summary.goal && <p>{data.summary.goal}</p>}
          <p>
            {clock(data.summary.focus_seconds)} focused out of{" "}
            {clock(data.summary.target_seconds)} planned.
          </p>
          {breakEnd ? (
            <p>
              {breakEnd > now
                ? `Break time remaining ${clock(Math.ceil((breakEnd - now) / 1000))}`
                : "Your break is over. Continue when you’re ready."}
            </p>
          ) : (
            <div>
              <Button
                variant="secondary"
                onClick={() => {
                  const time = Date.now();
                  setNow(time);
                  setBreakEnd(time + 300_000);
                }}
              >
                Take an optional 5-minute break
              </Button>
            </div>
          )}
        </Card>
      )}
      {!lessonId && plan.data && (
        <Card className="content-stack">
          <h2>Today’s learning plan</h2>
          <p>
            {plan.data.daily_goal_minutes
              ? `${plan.data.activity.today_minutes} of ${plan.data.daily_goal_minutes} study minutes`
              : `${plan.data.activity.today_minutes} minutes studied today`}
          </p>
          <p>
            {plan.data.mission?.done
              ? "Today’s mission is complete."
              : (plan.data.mission?.title ?? "Choose a task for this session")}
          </p>
          {plan.data.next?.progress.resume_lesson_id ? (
            <Link
              className="text-link"
              href={links.lesson(plan.data.next.progress.resume_lesson_id)}
            >
              Resume {plan.data.next.title}
            </Link>
          ) : (
            <Link className="text-link" href={links.explore}>
              Find a course to study
            </Link>
          )}
        </Card>
      )}
    </div>
  );
}
