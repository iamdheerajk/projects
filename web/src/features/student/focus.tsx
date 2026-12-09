"use client";

import { Suspense, useEffect, useRef, useState } from "react";
import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { create } from "zustand";
import { Button, Dropdown } from "@/components/ui/controls";
import { Card, Skeleton } from "@/components/ui/data";
import { staffDownload } from "@/features/marketing/services/public-api";
import {
  failure,
  links,
  QueryState,
  useStudent,
  useStudentMutation,
  type Progress,
} from "./data";

const useFocusPreference = create<{
  minutes: number;
  choose: (minutes: number) => void;
}>((set) => ({
  minutes: 25,
  choose: (minutes) => set({ minutes }),
}));

function FocusTimer() {
  const query = useStudent<{ started_at: string | null }>("focus");
  const mutation = useStudentMutation<unknown>();
  const started = query.error ? null : query.data?.started_at;
  const minutes = useFocusPreference((state) => state.minutes);
  const choose = useFocusPreference((state) => state.choose);
  const [now, setNow] = useState(0);
  useEffect(() => {
    const timer = window.setInterval(() => setNow(Date.now()), 1000);
    return () => window.clearInterval(timer);
  }, []);
  const elapsed =
    started && now
      ? Math.max(0, Math.floor((now - Date.parse(started)) / 1000))
      : 0;
  const remaining = Math.max(0, minutes * 60 - elapsed);
  return (
    <div className="student-stack">
      <h1 className="page-title">Focus Zone</h1>
      <QueryState
        pending={query.isPending}
        error={query.error}
        retry={() => void query.refetch()}
      />
      {query.data && !query.error && (
        <Card className="content-stack">
          <h2>Set aside time to study</h2>
          <p>
            A focus session runs until you stop it. Lesson study time is tracked
            separately.
          </p>
          <Dropdown
            id="focus-time"
            label="Target duration"
            value={minutes}
            disabled={!!started}
            onChange={(event) => choose(Number(event.target.value))}
          >
            {[15, 25, 45, 60].map((value) => (
              <option key={value} value={value}>
                {value} minutes
              </option>
            ))}
          </Dropdown>
          <p className="student-clock" aria-label="Time remaining">
            {Math.floor(remaining / 60)
              .toString()
              .padStart(2, "0")}
            :{(remaining % 60).toString().padStart(2, "0")}
          </p>
          {!!started && remaining === 0 && (
            <p role="status">Focus goal reached.</p>
          )}
          <div>
            <Button
              disabled={mutation.isPending}
              onClick={() =>
                mutation.mutate({
                  path: "focus",
                  values: { action: started ? "stop" : "start" },
                })
              }
            >
              {started ? "End focus session" : "Start focus session"}
            </Button>
          </div>
          {mutation.error && (
            <p role="alert" className="ui-field-error">
              {failure(mutation.error)}
            </p>
          )}
        </Card>
      )}
      <Link href={links.library} className="text-link">
        Resume a course in My Learning
      </Link>
    </div>
  );
}

type LessonData = {
  lesson: { id: number; title: string; body: string | null; video: boolean };
  course: { title: string; slug: string };
  lessons: { id: number; title: string }[];
  resources: { id: number; title: string }[];
  progress: Progress;
  position_seconds: number;
};

function LessonPlayer({ id }: { id: number }) {
  const route = `lessons/${id}`;
  const query = useStudent<LessonData>(route);
  const begin = useStudentMutation<{ session_id: number }>();
  const save = useStudentMutation<{ progress: Progress }>();
  const video = useRef<HTMLVideoElement>(null);
  const [session, setSession] = useState<number>();
  const detail = query.error ? undefined : query.data;
  const progress = save.data?.progress ?? detail?.progress;
  const nextIndex = detail?.lessons.findIndex((item) => item.id === id) ?? -1;
  const next = nextIndex >= 0 ? detail?.lessons[nextIndex + 1] : undefined;
  function record(complete: boolean) {
    if (!session) return;
    const position = Math.floor(video.current?.currentTime ?? 0);
    save.mutate(
      {
        path: `${route}/progress`,
        values: { session_id: session, complete, position_seconds: position },
      },
      { onSuccess: () => setSession(undefined) },
    );
  }
  return (
    <div className="student-stack student-player">
      <QueryState
        pending={query.isPending}
        error={query.error}
        retry={() => void query.refetch()}
      />
      {detail && (
        <>
          <Link className="text-link" href={links.course(detail.course.slug)}>
            {detail.course.title}
          </Link>
          <h1 className="page-title">{detail.lesson.title}</h1>
          <p>
            {progress?.completed ?? 0} of {progress?.total ?? 0} lessons
            complete
          </p>
          <Card className="content-stack">
            {detail.lesson.video && (
              <video
                ref={video}
                controls
                preload="metadata"
                crossOrigin="use-credentials"
                src={staffDownload(`/student/${route}/video`)}
                onLoadedMetadata={() => {
                  if (
                    video.current &&
                    detail.position_seconds > 0 &&
                    detail.position_seconds < video.current.duration
                  )
                    video.current.currentTime = detail.position_seconds;
                }}
              />
            )}
            {detail.lesson.body && (
              <p className="student-player-text">{detail.lesson.body}</p>
            )}
            {detail.resources.length > 0 && (
              <section className="content-stack">
                <h2>Resources</h2>
                <ul className="student-list">
                  {detail.resources.map((item) => (
                    <li key={item.id}>
                      <a
                        className="text-link"
                        href={staffDownload(
                          `/student/${route}/resources/${item.id}`,
                        )}
                      >
                        {item.title}
                      </a>
                    </li>
                  ))}
                </ul>
              </section>
            )}
            {progress?.completed_ids.includes(id) && (
              <p role="status">Lesson complete</p>
            )}
            {!session && (
              <div>
                <Button
                  disabled={begin.isPending}
                  onClick={() =>
                    begin.mutate(
                      { path: `${route}/start` },
                      { onSuccess: (data) => setSession(data.session_id) },
                    )
                  }
                >
                  Start study session
                </Button>
              </div>
            )}
            {session && (
              <div className="staff-actions">
                <Button
                  variant="secondary"
                  disabled={save.isPending}
                  onClick={() => record(false)}
                >
                  Save and pause
                </Button>
                <Button disabled={save.isPending} onClick={() => record(true)}>
                  Mark lesson complete
                </Button>
              </div>
            )}
            {save.isSuccess && <p role="status">Progress saved.</p>}
            {(begin.error || save.error) && (
              <p className="ui-field-error" role="alert">
                {failure(begin.error || save.error)}
              </p>
            )}
          </Card>
          {next && (
            <Link className="inline-cta" href={links.lesson(next.id)}>
              Next lesson: {next.title}
            </Link>
          )}
          <Card>
            <h2>Course lessons</h2>
            <ol className="article-list">
              {detail.lessons.map((lesson) => (
                <li key={lesson.id}>
                  {lesson.id === id ? (
                    <span aria-current="page">{lesson.title}</span>
                  ) : (
                    <Link className="text-link" href={links.lesson(lesson.id)}>
                      {lesson.title}
                    </Link>
                  )}
                </li>
              ))}
            </ol>
          </Card>
        </>
      )}
    </div>
  );
}

function FocusContent() {
  const lesson = useSearchParams().get("lesson");
  return lesson && /^\d{1,12}$/.test(lesson) ? (
    <LessonPlayer key={lesson} id={Number(lesson)} />
  ) : (
    <FocusTimer />
  );
}

export function FocusZone() {
  return (
    <Suspense fallback={<Skeleton label="Loading your Focus Zone" />}>
      <FocusContent />
    </Suspense>
  );
}
