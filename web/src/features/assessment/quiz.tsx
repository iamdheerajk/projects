"use client";

import { useEffect, useRef, useState } from "react";
import { useQueryClient } from "@tanstack/react-query";
import { Button } from "@/components/ui/controls";
import { QueryState, failure, useStudent } from "@/features/student/data";
import {
  staffRead,
  staffWrite,
} from "@/features/marketing/services/public-api";
import { questionTypes, type Kind } from "./author";

type Answer = { question_id: number; options: number[]; text: string };
type Question = {
  id: number;
  prompt: string;
  kind: Kind;
  options: { id: number; body: string }[];
};
type Attempt = {
  id: number;
  attempt_number: number;
  revision: number;
  status: "in_progress" | "under_review" | "graded";
  expires_at: string | null;
  score: number | null;
  passed: boolean | null;
  draft: Answer[];
  feedback: {
    question_id: number;
    prompt: string;
    explanation: string | null;
    feedback: string | null;
    is_correct: boolean | number | null;
  }[];
};
type Quiz = {
  title: string;
  time_limit_seconds: number | null;
  attempt_limit: number | null;
  pass_score: number;
  attempts_used: number;
  server_time: string;
  csrf_token: string;
  questions: Question[];
  attempt: Attempt | null;
  history: { id: number; attempt_number: number; score: number | null }[];
};
type Selection = { attempt: Attempt; deadline: number | null };
function remainingLabel(value: number) {
  return `${Math.floor(value / 60)}:${String(value % 60).padStart(2, "0")}`;
}

function QuizRunner({
  quiz,
  selection,
  route,
  update,
}: {
  quiz: Quiz;
  selection: Selection;
  route: string;
  update: (attempt: Attempt) => void;
}) {
  const { attempt, deadline } = selection;
  const [index, setIndex] = useState(0);
  const [answers, setAnswers] = useState<Answer[]>(attempt.draft);
  const [confirmed, setConfirmed] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const [time, setTime] = useState<number | null>(null);
  const expiredRequest = useRef(false);
  const question = quiz.questions[index];
  const answer = answers.find((item) => item.question_id === question?.id);
  const expired = time === 0;
  const complete = answers.length === quiz.questions.length;

  useEffect(() => {
    if (deadline === null) return;
    function tick() {
      const left = Math.max(
        0,
        Math.ceil(((deadline ?? 0) - Date.now()) / 1000),
      );
      setTime(left);
    }
    const timer = window.setInterval(tick, 250);
    return () => window.clearInterval(timer);
  }, [deadline]);

  useEffect(() => {
    if (!expired || busy || expiredRequest.current) return;
    expiredRequest.current = true;
    void staffRead<Attempt>(`/student/${route}/attempts/${attempt.id}`).then(
      update,
      () => {
        setError(
          "The timer ended. Reload the attempt to see your saved result.",
        );
      },
    );
  }, [expired, route, attempt.id, update, busy]);

  function change(options: number[], text = "") {
    const rest = answers.filter((item) => item.question_id !== question.id);
    setNotice("");
    setAnswers(
      options.length || text.trim()
        ? [...rest, { question_id: question.id, options, text }]
        : rest,
    );
  }

  async function send(action: "save" | "submit", nextIndex?: number) {
    if (busy || expired) return;
    setBusy(true);
    setError("");
    try {
      const result = await staffWrite<Attempt>(
        `/student/${route}/attempts/${attempt.id}`,
        {
          action,
          revision: attempt.revision,
          answers,
        },
        quiz.csrf_token,
      );
      update(result);
      if (action === "save" && result.status === "in_progress") {
        setNotice("Answers saved");
        if (nextIndex !== undefined) setIndex(nextIndex);
      }
    } catch (problem) {
      setError(failure(problem));
    } finally {
      setBusy(false);
    }
  }

  if (!question) return <p>No questions are available.</p>;
  return (
    <div className="content-stack">
      <div className="staff-actions assessment-toolbar">
        <strong>
          Question {index + 1} of {quiz.questions.length}
        </strong>
        <span>{answers.length} answered</span>
        {time !== null && (
          <span className="assessment-clock" aria-label="Time remaining">
            {remainingLabel(time)}
          </span>
        )}
      </div>
      <nav aria-label="Quiz questions" className="staff-actions">
        {quiz.questions.map((item, i) => (
          <Button
            key={item.id}
            variant={index === i ? "primary" : "secondary"}
            aria-current={index === i ? "step" : undefined}
            aria-label={`Question ${i + 1}${answers.some((value) => value.question_id === item.id) ? ", answered" : ""}`}
            disabled={busy || expired}
            onClick={() => void send("save", i)}
          >
            {i + 1}
          </Button>
        ))}
      </nav>
      <fieldset
        className="learning-question content-stack"
        disabled={busy || expired}
        key={question.id}
      >
        <legend>{question.prompt}</legend>
        <p className="ui-hint">
          {questionTypes[question.kind]}
          {question.kind === "multiple_select"
            ? " · Select every option that applies."
            : ""}
        </p>
        {question.options.map((option) => (
          <label className="check-label" key={option.id}>
            <input
              name={`question-${question.id}`}
              type={question.kind === "multiple_select" ? "checkbox" : "radio"}
              checked={answer?.options.includes(option.id) ?? false}
              onChange={(event) => {
                const picked = answer?.options ?? [];
                change(
                  question.kind !== "multiple_select"
                    ? [option.id]
                    : event.target.checked
                      ? [...picked, option.id]
                      : picked.filter((id) => id !== option.id),
                );
              }}
            />
            {option.body}
          </label>
        ))}
        {question.kind === "fill_blank" && (
          <label className="ui-field">
            <span>Your answer</span>
            <input
              className="ui-input"
              value={answer?.text ?? ""}
              maxLength={3000}
              onChange={(event) => change([], event.target.value)}
            />
          </label>
        )}
        {question.kind === "short_answer" && (
          <label className="ui-field">
            <span>Your answer</span>
            <textarea
              className="ui-input"
              rows={4}
              value={answer?.text ?? ""}
              maxLength={3000}
              onChange={(event) => change([], event.target.value)}
            />
          </label>
        )}
      </fieldset>
      <div className="staff-actions">
        <Button
          variant="secondary"
          disabled={index === 0 || busy || expired}
          onClick={() => void send("save", index - 1)}
        >
          Previous question
        </Button>
        <Button
          variant="secondary"
          disabled={index === quiz.questions.length - 1 || busy || expired}
          onClick={() => void send("save", index + 1)}
        >
          Next question
        </Button>
        <Button
          variant="quiet"
          disabled={busy || expired}
          onClick={() => void send("save")}
        >
          Save answers
        </Button>
      </div>
      <label className="check-label">
        <input
          type="checkbox"
          checked={confirmed}
          disabled={busy || expired || !complete}
          onChange={(event) => setConfirmed(event.target.checked)}
        />{" "}
        Confirm final submission
      </label>
      <div>
        <Button
          disabled={!confirmed || !complete || busy || expired}
          onClick={() => void send("submit")}
        >
          Submit quiz
        </Button>
      </div>
      {notice && <p role="status">{notice}</p>}
      {expired && (
        <p role="status">
          Time is up. The server submits your last saved answers.
        </p>
      )}
      {error && (
        <div className="staff-actions">
          <p role="alert" className="ui-field-error">
            {error}
          </p>
          <Button
            variant="secondary"
            onClick={() =>
              void staffRead<Attempt>(
                `/student/${route}/attempts/${attempt.id}`,
              ).then(
                (result) => {
                  update(result);
                  setAnswers(result.draft);
                  setError("");
                },
                () => setError("Couldn’t reload saved answers."),
              )
            }
          >
            Reload saved attempt
          </Button>
        </div>
      )}
    </div>
  );
}

export function KnowledgeCheck({ path, id }: { path: string; id: number }) {
  const route = `${path}/quizzes/${id}`;
  const query = useStudent<Quiz>(route);
  const client = useQueryClient();
  const [selected, setSelected] = useState<Selection>();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const key = useRef<string>(null);
  const quiz = query.data;
  const saved =
    selected ??
    (quiz?.attempt
      ? {
          attempt: quiz.attempt,
          deadline: quiz.attempt.expires_at
            ? query.dataUpdatedAt +
              Date.parse(quiz.attempt.expires_at) -
              Date.parse(quiz.server_time)
            : null,
        }
      : undefined);
  const attempt = saved?.attempt;
  function update(result: Attempt) {
    setSelected({ attempt: result, deadline: saved?.deadline ?? null });
    if (result.status !== "in_progress") {
      void query.refetch();
      void client.invalidateQueries({ queryKey: ["student", path] });
    }
  }
  async function start() {
    setBusy(true);
    setError("");
    try {
      key.current ??= crypto.randomUUID();
      const result = await staffWrite<Attempt & { server_time: string }>(
        `/student/${route}/attempts`,
        { operation_key: key.current },
        quiz?.csrf_token,
      );
      setSelected({
        attempt: result,
        deadline: result.expires_at
          ? Date.now() +
            Date.parse(result.expires_at) -
            Date.parse(result.server_time)
          : null,
      });
      key.current = null;
      void query.refetch();
    } catch (problem) {
      setError(failure(problem));
    } finally {
      setBusy(false);
    }
  }
  const limitReached =
    quiz?.attempt_limit != null && quiz.attempts_used >= quiz.attempt_limit;
  return (
    <div className="content-stack">
      <QueryState
        pending={query.isPending}
        error={query.error}
        retry={() => void query.refetch()}
      />
      {quiz && saved && attempt?.status === "in_progress" ? (
        <QuizRunner
          key={attempt.id}
          quiz={quiz}
          selection={saved}
          route={route}
          update={update}
        />
      ) : (
        quiz && (
          <>
            <p>
              {quiz.questions.length} questions · Pass mark {quiz.pass_score}%
              {quiz.time_limit_seconds
                ? ` · ${quiz.time_limit_seconds / 60} minutes`
                : ""}
            </p>
            {quiz.attempt_limit !== null && (
              <p>
                {quiz.attempts_used} of {quiz.attempt_limit} attempts used
              </p>
            )}
            {attempt && (
              <div className="content-stack">
                <p role="status">
                  {attempt.status === "under_review"
                    ? "Short answers are awaiting review."
                    : `${attempt.passed ? "Passed" : "Score"} · ${attempt.score}%`}
                </p>
                {attempt.feedback.map((item) => (
                  <div
                    className="learning-question content-stack"
                    key={item.question_id}
                  >
                    <strong>{item.prompt}</strong>
                    <p>
                      {item.is_correct === null
                        ? "Awaiting review"
                        : item.is_correct
                          ? "Correct"
                          : "Incorrect or unanswered"}
                    </p>
                    {item.explanation && (
                      <p className="student-player-text">{item.explanation}</p>
                    )}
                    {item.feedback && (
                      <p className="student-player-text">{item.feedback}</p>
                    )}
                  </div>
                ))}
              </div>
            )}
            {quiz.history.length > 0 && (
              <DropdownHistory
                value={attempt?.id}
                history={quiz.history}
                change={async (value) => {
                  try {
                    update(
                      await staffRead<Attempt>(
                        `/student/${route}/attempts/${value}`,
                      ),
                    );
                  } catch (problem) {
                    setError(failure(problem));
                  }
                }}
              />
            )}
            {limitReached ? (
              <p>All attempts used</p>
            ) : (
              <div>
                <Button
                  disabled={busy || !quiz.questions.length}
                  onClick={() => void start()}
                >
                  {quiz.attempts_used ? "Start another attempt" : "Start quiz"}
                </Button>
              </div>
            )}
          </>
        )
      )}
      {error && (
        <p role="alert" className="ui-field-error">
          {error}
        </p>
      )}
    </div>
  );
}

function DropdownHistory({
  value,
  history,
  change,
}: {
  value?: number;
  history: Quiz["history"];
  change: (id: number) => Promise<void>;
}) {
  return (
    <label className="ui-field">
      <span>Previous attempts</span>
      <select
        className="ui-input"
        value={value ?? ""}
        onChange={(event) => {
          if (event.target.value) void change(Number(event.target.value));
        }}
      >
        <option value="">Select an attempt</option>
        {history.map((attempt) => (
          <option key={attempt.id} value={attempt.id}>
            Attempt {attempt.attempt_number} ·{" "}
            {attempt.score === null ? "Awaiting review" : `${attempt.score}%`}
          </option>
        ))}
      </select>
    </label>
  );
}
