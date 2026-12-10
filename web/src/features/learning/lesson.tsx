"use client";

import Link from "next/link";
import {
  ArrowLeft,
  ArrowRight,
  BookOpen,
  CheckCircle2,
  List,
  Maximize,
  Timer,
} from "lucide-react";
import { useQueryClient } from "@tanstack/react-query";
import { useEffect, useRef, useState } from "react";
import { Button, buttonClass } from "@/components/ui/controls";
import { Card, ProgressBar } from "@/components/ui/data";
import { staffDownload } from "@/features/marketing/services/public-api";
import {
  links,
  QueryState,
  useStudent,
  type Progress,
} from "@/features/student/data";
import { VideoPlayer } from "@/features/video/player";
import { useLessonSync, type Completion } from "./sync";
import { FocusTimer } from "./timer";
import { LessonNotes, MentorSupport } from "./work";
import { KnowledgeCheck } from "@/features/assessment/quiz";
import { AssignmentWork } from "@/features/assessment/assignment";

type LessonLink = { id: number; title: string };
type Module = {
  id: number;
  title: string;
  total: number;
  completed: number;
  lessons: LessonLink[];
};
type Detail = {
  lesson: LessonLink & {
    body: string | null;
    video: boolean;
    module_id: number;
  };
  course: { title: string; slug: string };
  lessons: LessonLink[];
  modules: Module[];
  resources: LessonLink[];
  progress: Progress;
  completion: Completion;
  position_seconds: number;
};

function Curriculum({ detail }: { detail: Detail }) {
  const complete = new Set(detail.progress.completed_ids);
  return (
    <nav
      aria-label="Course curriculum"
      className="lesson-curriculum content-stack"
    >
      <h2>Course curriculum</h2>
      {detail.modules.map((module) => {
        const done = module.lessons.filter((lesson) =>
          complete.has(lesson.id),
        ).length;
        return (
          <details
            key={module.id}
            className="learning-disclosure"
            open={module.id === detail.lesson.module_id || undefined}
          >
            <summary>
              {module.title}
              <span>
                {done}/{module.total}
              </span>
            </summary>
            <ProgressBar
              label={`${module.title} progress`}
              value={Math.round((100 * done) / module.total)}
            />
            <ol className="lesson-curriculum-list">
              {module.lessons.map((lesson) => (
                <li key={lesson.id}>
                  <Link
                    href={links.lesson(lesson.id)}
                    aria-current={
                      lesson.id === detail.lesson.id ? "page" : undefined
                    }
                  >
                    {complete.has(lesson.id) ? (
                      <CheckCircle2 size={17} aria-label="Completed" />
                    ) : (
                      <BookOpen size={16} aria-hidden />
                    )}
                    {lesson.title}
                  </Link>
                </li>
              ))}
            </ol>
            <p className="ui-hint">
              {done === module.total
                ? "Module checkpoint reached"
                : `Module checkpoint after ${module.total - done} more ${module.total - done === 1 ? "lesson" : "lessons"}`}
            </p>
          </details>
        );
      })}
    </nav>
  );
}

function RecoveryReminder() {
  const [enabled, setEnabled] = useState(false);
  const [show, setShow] = useState(false);
  useEffect(() => {
    if (!enabled) return;
    let hiddenAt: number | null = null;
    const change = () => {
      if (document.hidden) hiddenAt = Date.now();
      else {
        if (hiddenAt !== null && Date.now() - hiddenAt >= 5000) setShow(true);
        hiddenAt = null;
      }
    };
    document.addEventListener("visibilitychange", change);
    return () => document.removeEventListener("visibilitychange", change);
  }, [enabled]);
  return (
    <div className="content-stack">
      <label className="check-label">
        <input
          type="checkbox"
          checked={enabled}
          onChange={(event) => {
            setEnabled(event.target.checked);
            if (!event.target.checked) setShow(false);
          }}
        />
        Remind me to refocus when I return to this lesson
      </label>
      {show && (
        <div className="staff-actions">
          <p role="status">
            Welcome back. Continue when you’re ready, or take a short break.
          </p>
          <Button variant="quiet" onClick={() => setShow(false)}>
            Dismiss
          </Button>
        </div>
      )}
    </div>
  );
}

function LessonScreen({ detail, id }: { detail: Detail; id: number }) {
  const client = useQueryClient();
  const [showCurriculum, setShowCurriculum] = useState(true);
  const [showTimer, setShowTimer] = useState(false);
  const [quiet, setQuiet] = useState(false);
  const [selectedQuiz, setSelectedQuiz] = useState<number>();
  const section = useRef<HTMLDivElement>(null);
  const video = useRef<HTMLVideoElement>(null);
  const [initialPosition] = useState(detail.position_seconds);
  useEffect(() => {
    const hash = window.location.hash;
    if (hash !== "#mentor-support" && !/^#assignment-\d+$/.test(hash)) return;
    const target = document.getElementById(hash.slice(1));
    if (target instanceof HTMLDetailsElement) target.open = true;
    target?.scrollIntoView({ block: "start" });
    target?.querySelector("summary")?.focus({ preventScroll: true });
  }, [id]);
  const path = `lessons/${id}`;
  const sync = useLessonSync(id, video, (update) => {
    client.setQueryData<Detail>(
      ["student", path, ""],
      (cached) =>
        cached && {
          ...cached,
          progress: update.progress,
          position_seconds: update.position_seconds ?? cached.position_seconds,
          completion: update.completion ?? cached.completion,
        },
    );
    const previous = detail.progress.completed_ids.includes(id);
    if (!previous && update.progress.completed_ids.includes(id)) {
      void client.invalidateQueries({ queryKey: ["student", "dashboard"] });
      void client.invalidateQueries({ queryKey: ["student", "engagement"] });
      void client.invalidateQueries({ queryKey: ["student", "library"] });
    }
  });
  const at = detail.lessons.findIndex((lesson) => lesson.id === id);
  const previous = detail.lessons[at - 1];
  const next = detail.lessons[at + 1];
  const done = detail.progress.completed_ids.includes(id);
  const requirements = detail.completion;
  const awaitingReview = requirements.tasks.some(
    (task) =>
      task.approval_required &&
      ["submitted", "pending", "pending_review", "under_review"].includes(
        task.submission_status ?? "",
      ),
  );
  useEffect(() => {
    function exit() {
      if (!document.fullscreenElement) setQuiet(false);
    }
    document.addEventListener("fullscreenchange", exit);
    return () => document.removeEventListener("fullscreenchange", exit);
  }, []);

  async function fullscreen() {
    if (quiet) {
      if (document.fullscreenElement === section.current)
        await document.exitFullscreen().catch(() => {});
      setQuiet(false);
      return;
    }
    setQuiet(true);
    if (section.current?.requestFullscreen)
      await section.current.requestFullscreen().catch(() => {});
  }

  return (
    <div
      className={`lesson-engine ${quiet ? "lesson-quiet" : ""}`}
      ref={section}
    >
      <header className="lesson-banner">
        <div className="content-stack">
          <Link className="lesson-back" href={links.course(detail.course.slug)}>
            {detail.course.title}
          </Link>
          <h1>{detail.lesson.title}</h1>
          <p>
            {done
              ? "Lesson complete"
              : `Lesson ${at + 1} of ${detail.progress.total}`}
          </p>
        </div>
        <div className="staff-actions lesson-actions">
          <Button
            variant="secondary"
            aria-expanded={showCurriculum && !quiet}
            onClick={() => {
              if (quiet) setQuiet(false);
              else setShowCurriculum(!showCurriculum);
            }}
          >
            <List size={17} aria-hidden /> Curriculum
          </Button>
          <Button
            variant="secondary"
            aria-expanded={showTimer}
            onClick={() => setShowTimer(!showTimer)}
          >
            <Timer size={17} aria-hidden /> Timer
          </Button>
          <Button
            variant="secondary"
            aria-pressed={quiet}
            onClick={() => void fullscreen()}
          >
            <Maximize size={17} aria-hidden />{" "}
            {quiet ? "Exit focus view" : "Fullscreen focus"}
          </Button>
        </div>
      </header>
      <div
        className={`lesson-columns ${showCurriculum && !quiet ? "" : "lesson-columns--single"}`}
      >
        <div className="content-stack lesson-primary">
          {showTimer && <FocusTimer lessonId={id} />}
          <Card className="content-stack">
            {detail.lesson.video && (
              <VideoPlayer
                path={`/student/${path}/playback`}
                samplePath={`/student/${path}/playback-samples`}
                label={detail.lesson.title}
                elementRef={video}
                initialPosition={initialPosition}
              />
            )}
            {detail.lesson.body && (
              <p className="student-player-text">{detail.lesson.body}</p>
            )}
            {!detail.lesson.body && !detail.lesson.video && (
              <p>Work through the lesson activities below.</p>
            )}
            <div className="content-stack">
              {detail.lesson.video && (
                <p>
                  {requirements.video_percent}% watched ·{" "}
                  {requirements.required_video_percent}% required
                </p>
              )}
              {requirements.quizzes.length > 0 && (
                <p>
                  {requirements.checks_done
                    ? "Knowledge checks passed"
                    : "Pass the remaining knowledge checks"}
                </p>
              )}
              {requirements.tasks.length > 0 && (
                <p>
                  {requirements.tasks_done
                    ? "Practical work submitted"
                    : awaitingReview
                      ? "Practical work is awaiting instructor review"
                      : "Complete the required practical work"}
                </p>
              )}
              <div className="staff-actions">
                {!detail.lesson.video &&
                  !requirements.content_done &&
                  !done && (
                    <Button onClick={() => void sync.save({ complete: true })}>
                      Confirm reading complete
                    </Button>
                  )}
                {detail.lesson.video && (
                  <Button
                    variant="secondary"
                    onClick={() => {
                      video.current?.pause();
                      void sync.save();
                    }}
                  >
                    Save position
                  </Button>
                )}
                <span className="ui-hint" role="status">
                  {sync.status}
                </span>
                {(sync.status.includes("session ended") ||
                  sync.status.includes("start progress")) && (
                  <Button variant="secondary" onClick={sync.reconnect}>
                    Reconnect progress
                  </Button>
                )}
              </div>
            </div>
          </Card>
          <nav aria-label="Adjacent lessons" className="lesson-steps">
            {previous && (
              <Link
                className={buttonClass("secondary")}
                href={links.lesson(previous.id)}
              >
                <ArrowLeft size={16} aria-hidden /> Previous lesson
              </Link>
            )}
            {next && (
              <Link
                className={buttonClass("primary")}
                href={links.lesson(next.id)}
              >
                Next lesson <ArrowRight size={16} aria-hidden />
              </Link>
            )}
            {!next &&
              detail.progress.resume_lesson_id !== id &&
              detail.progress.resume_lesson_id && (
                <Link
                  className={buttonClass("primary")}
                  href={links.lesson(detail.progress.resume_lesson_id)}
                >
                  Resume unfinished lesson
                </Link>
              )}
            {!next && detail.progress.completed === detail.progress.total && (
              <Link className={buttonClass("primary")} href={links.library}>
                Return to My Learning
              </Link>
            )}
          </nav>
          <RecoveryReminder />
          <div className="lesson-study content-stack">
            {requirements.quizzes.map((quiz) => (
              <details className="learning-disclosure" key={quiz.id}>
                <summary>
                  Knowledge check · {quiz.title}
                  <span>
                    {quiz.best_score === null ? "" : `Best ${quiz.best_score}%`}
                  </span>
                </summary>
                {selectedQuiz === quiz.id ? (
                  <KnowledgeCheck path={path} id={quiz.id} />
                ) : (
                  <div>
                    <Button
                      variant="secondary"
                      onClick={() => setSelectedQuiz(quiz.id)}
                    >
                      Open knowledge check
                    </Button>
                  </div>
                )}
              </details>
            ))}
            {requirements.tasks.map((task) => (
              <details
                id={`assignment-${task.id}`}
                className="learning-disclosure"
                key={task.id}
              >
                <summary>
                  {task.kind === "practical"
                    ? "Practical challenge"
                    : "Assignment"}{" "}
                  · {task.title}
                </summary>
                <AssignmentWork id={task.id} />
              </details>
            ))}
            <details className="learning-disclosure">
              <summary>Lesson notes</summary>
              <LessonNotes path={path} />
            </details>
            <details className="learning-disclosure">
              <summary>
                Resources<span>{detail.resources.length}</span>
              </summary>
              {detail.resources.length ? (
                <ul className="student-list">
                  {detail.resources.map((resource) => (
                    <li key={resource.id}>
                      <a
                        className="text-link"
                        href={staffDownload(
                          `/student/${path}/resources/${resource.id}`,
                        )}
                      >
                        {resource.title}
                      </a>
                    </li>
                  ))}
                </ul>
              ) : (
                <p>No downloadable resources for this lesson.</p>
              )}
            </details>
            <details id="mentor-support" className="learning-disclosure">
              <summary>Mentor support</summary>
              <MentorSupport path={path} />
            </details>
          </div>
        </div>
        {showCurriculum && !quiet && <Curriculum detail={detail} />}
      </div>
    </div>
  );
}

export function LearningLesson({ id }: { id: number }) {
  const query = useStudent<Detail>(`lessons/${id}`, "", true);
  const pending =
    query.isPending || (query.isFetching && !query.isFetchedAfterMount);
  return (
    <>
      <QueryState
        pending={pending}
        error={query.error}
        retry={() => void query.refetch()}
      />
      {query.data && !query.error && !pending && (
        <LessonScreen detail={query.data} id={id} />
      )}
    </>
  );
}
