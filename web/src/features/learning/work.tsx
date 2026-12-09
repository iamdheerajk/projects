"use client";

import { useRef, useState, type FormEvent } from "react";
import { Button } from "@/components/ui/controls";
import {
  failure,
  QueryState,
  useStudent,
  useStudentMutation,
} from "@/features/student/data";
import { PublicApiError } from "@/features/marketing/services/public-api";
import type { Completion } from "./sync";

export function LessonNotes({ path }: { path: string }) {
  const query = useStudent<{ body: string; revision: number }>(`${path}/notes`);
  const mutation = useStudentMutation<{ body: string; revision: number }>();
  const [draft, setDraft] = useState<{ body: string; revision: number }>();
  const saved = query.data;
  const value = draft ?? saved;
  const conflict =
    mutation.error instanceof PublicApiError && mutation.error.status === 409;
  return (
    <section className="content-stack">
      <QueryState
        pending={query.isPending}
        error={query.error}
        retry={() => void query.refetch()}
      />
      {value && (
        <form
          className="content-stack"
          onSubmit={(event) => {
            event.preventDefault();
            mutation.mutate(
              { path: `${path}/notes`, values: value },
              { onSuccess: (data) => setDraft(data) },
            );
          }}
        >
          <label className="ui-field">
            <span>Private lesson notes</span>
            <textarea
              className="ui-input"
              rows={5}
              maxLength={12000}
              disabled={mutation.isPending}
              value={value.body}
              onChange={(event) => {
                setDraft({ ...value, body: event.target.value });
                mutation.reset();
              }}
            />
          </label>
          <div className="staff-actions">
            <Button type="submit" disabled={mutation.isPending || conflict}>
              Save notes
            </Button>
            {mutation.isSuccess && <span role="status">Notes saved</span>}
            {conflict && (
              <Button
                variant="secondary"
                onClick={async () => {
                  const latest = await query.refetch();
                  if (latest.data && !latest.error) {
                    setDraft({
                      body: value.body,
                      revision: latest.data.revision,
                    });
                    mutation.reset();
                  }
                }}
              >
                Keep my draft and recheck revision
              </Button>
            )}
          </div>
          {mutation.error && (
            <p role="alert">
              {conflict
                ? "These notes changed in another tab. Your draft is still here. Review and save it when ready."
                : failure(mutation.error)}
            </p>
          )}
          {conflict && saved && (
            <details>
              <summary>View saved notes</summary>
              <p className="student-player-text">
                {saved.body || "No saved notes"}
              </p>
            </details>
          )}
        </form>
      )}
    </section>
  );
}

type Question = {
  id: number;
  prompt: string;
  options: { id: number; body: string }[];
};

export function KnowledgeCheck({ path, id }: { path: string; id: number }) {
  const route = `${path}/quizzes/${id}`;
  const query = useStudent<{ questions: Question[]; pass_score: number }>(
    route,
  );
  const mutation = useStudentMutation<{ score: number; passed: boolean }>();
  const operation = useRef<{ key: string; answers: string }>(null);
  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const answers = [...new FormData(event.currentTarget).values()].map(Number);
    const signature = JSON.stringify(answers);
    if (operation.current?.answers !== signature)
      operation.current = { key: crypto.randomUUID(), answers: signature };
    mutation.mutate(
      {
        path: route,
        values: { answers, operation_key: operation.current.key },
      },
      {
        onSuccess: () => {
          operation.current = null;
        },
      },
    );
  }
  return (
    <div className="content-stack">
      <QueryState
        pending={query.isPending}
        error={query.error}
        retry={() => void query.refetch()}
      />
      {query.data && (
        <form className="content-stack" onSubmit={submit}>
          <p className="ui-hint">
            Choose one answer per question. Pass mark {query.data.pass_score}%.
          </p>
          {query.data.questions.map((question) => (
            <fieldset className="learning-question" key={question.id}>
              <legend>{question.prompt}</legend>
              {question.options.map((option) => (
                <label key={option.id} className="check-label">
                  <input
                    type="radio"
                    value={option.id}
                    name={`question-${question.id}`}
                    required
                  />
                  {option.body}
                </label>
              ))}
            </fieldset>
          ))}
          <div>
            <Button
              type="submit"
              disabled={mutation.isPending || !query.data.questions.length}
            >
              Check answers
            </Button>
          </div>
          {mutation.data && (
            <p role="status">
              {mutation.data.passed ? "Passed" : "Try another attempt"} ·{" "}
              {mutation.data.score}%
            </p>
          )}
          {mutation.error && <p role="alert">{failure(mutation.error)}</p>}
        </form>
      )}
    </div>
  );
}

export function LessonTask({ task }: { task: Completion["tasks"][number] }) {
  const mutation = useStudentMutation<{ submitted: boolean }>();
  return (
    <div className="content-stack">
      <p className="student-player-text">{task.instructions}</p>
      {task.submission_status || mutation.isSuccess ? (
        <p role="status">Submission received</p>
      ) : !task.submission_open ? (
        <p>The submission deadline has passed.</p>
      ) : (
        <form
          className="content-stack"
          onSubmit={(event) => {
            event.preventDefault();
            mutation.mutate({
              path: `assignments/${task.id}/submit`,
              values: {
                response: new FormData(event.currentTarget).get("response"),
              },
            });
          }}
        >
          <label className="ui-field">
            <span>Your response</span>
            <textarea
              className="ui-input"
              name="response"
              rows={4}
              maxLength={6000}
              required
            />
          </label>
          <div>
            <Button type="submit" disabled={mutation.isPending}>
              Submit work
            </Button>
          </div>
          {mutation.error && <p role="alert">{failure(mutation.error)}</p>}
        </form>
      )}
    </div>
  );
}

type Ticket = {
  id: number;
  body: string;
  status: string;
  reply: string | null;
};

export function MentorSupport({ path }: { path: string }) {
  const route = `${path}/support`;
  const query = useStudent<Ticket[]>(route);
  const mutation = useStudentMutation<Ticket[]>();
  const [draft, setDraft] = useState("");
  const operation = useRef<{ body: string; key: string }>(null);
  return (
    <section className="content-stack">
      <QueryState
        pending={query.isPending}
        error={query.error}
        retry={() => void query.refetch()}
      />
      {query.data?.map((ticket) => (
        <article className="learning-question" key={ticket.id}>
          <p className="student-player-text">{ticket.body}</p>
          {ticket.reply ? (
            <p className="student-player-text">
              <strong>Mentor reply</strong>
              <br />
              {ticket.reply}
            </p>
          ) : (
            <p className="ui-hint">Waiting for a reply</p>
          )}
        </article>
      ))}
      <form
        className="content-stack"
        onSubmit={(event) => {
          event.preventDefault();
          if (operation.current?.body !== draft)
            operation.current = { body: draft, key: crypto.randomUUID() };
          mutation.mutate(
            {
              path: route,
              values: { body: draft, operation_key: operation.current.key },
            },
            {
              onSuccess: () => {
                setDraft("");
                operation.current = null;
              },
            },
          );
        }}
      >
        <label className="ui-field">
          <span>Ask a mentor about this lesson</span>
          <textarea
            className="ui-input"
            rows={4}
            maxLength={3000}
            value={draft}
            required
            disabled={mutation.isPending}
            onChange={(event) => setDraft(event.target.value)}
          />
        </label>
        <div>
          <Button type="submit" disabled={mutation.isPending}>
            Send question
          </Button>
        </div>
        {mutation.isSuccess && <p role="status">Question sent</p>}
        {mutation.error && <p role="alert">{failure(mutation.error)}</p>}
      </form>
    </section>
  );
}
