"use client";

import { useRef, useState, type FormEvent } from "react";
import { useQueryClient } from "@tanstack/react-query";
import { Button, Field } from "@/components/ui/controls";
import { errorText } from "@/features/admin/shared";
import {
  staffDownload,
  staffWrite,
} from "@/features/marketing/services/public-api";
import { QueryState, useStudent, type Row } from "@/features/student/data";

export type Criterion = {
  id: number;
  name: string;
  max_score: string | number;
};
export type Evidence = {
  id: number;
  file_name: string;
  size_bytes: number | null;
};
export type Submission = {
  id: number;
  attempt_number: number;
  status: string;
  revision: number;
  response: string | null;
  repository_url: string | null;
  project_url: string | null;
  code: string | null;
  files: Evidence[];
  feedback: string | null;
  score: string | number | null;
  scores: {
    rubric_criterion_id: number;
    name: string;
    max_score: string;
    score: string;
    comment: string | null;
  }[];
};
type Assignment = {
  id: number;
  title: string;
  instructions: string;
  code_language: string | null;
  starter_code: string | null;
  can_work: boolean;
  approval_required: boolean;
  rubric: Criterion[];
  skills: { id: number; name: string }[];
  submission: Submission | null;
  history: Submission[];
};
export const statusLabel = (status: string) =>
  ({
    draft: "Draft",
    submitted: "Submitted",
    under_review: "Under review",
    revision_requested: "Revision requested",
    approved: "Approved",
    graded: "Graded",
    reviewed: "Reviewed",
    pending_review: "Under review",
    pending: "Under review",
  })[status] ?? status;

export function EvidenceLinks({
  submission,
  path,
}: {
  submission: Submission;
  path: string;
}) {
  return (
    <ul className="student-list">
      {submission.files.map((file) => (
        <li key={file.id}>
          <a className="text-link" href={staffDownload(`${path}/${file.id}`)}>
            {file.file_name}
          </a>
        </li>
      ))}
    </ul>
  );
}

export function SubmissionContent({
  entry,
  path,
}: {
  entry: Submission;
  path: string;
}) {
  return (
    <div className="content-stack">
      <p>
        <strong>{statusLabel(entry.status)}</strong> · Attempt{" "}
        {entry.attempt_number}
      </p>
      {entry.response && (
        <p className="student-player-text">{entry.response}</p>
      )}
      {entry.code && (
        <pre className="lesson-code assessment-code" tabIndex={0}>
          <code>{entry.code}</code>
        </pre>
      )}
      <div className="staff-actions">
        {entry.repository_url?.startsWith("https://") && (
          <a
            className="text-link"
            href={entry.repository_url}
            target="_blank"
            rel="noreferrer noopener"
          >
            GitHub repository
          </a>
        )}
        {entry.project_url?.startsWith("https://") && (
          <a
            className="text-link"
            href={entry.project_url}
            target="_blank"
            rel="noreferrer noopener"
          >
            Live project
          </a>
        )}
      </div>
      {entry.files.length > 0 && (
        <EvidenceLinks submission={entry} path={path} />
      )}
      {entry.score != null && <p>Score {entry.score}%</p>}
      {entry.feedback && (
        <p className="student-player-text">
          <strong>Instructor feedback</strong>
          <br />
          {entry.feedback}
        </p>
      )}
      {entry.scores.length > 0 && (
        <ul className="student-list">
          {entry.scores.map((score) => (
            <li key={score.rubric_criterion_id}>
              {score.name} · {score.score} / {score.max_score}
              {score.comment && (
                <p className="student-player-text">{score.comment}</p>
              )}
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}

export function AssignmentWork({ id }: { id: number }) {
  const route = `assignments/${id}`;
  const query = useStudent<Assignment>(route);
  const client = useQueryClient();
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState("");
  const [error, setError] = useState("");
  const assignment = query.data;
  const current = assignment?.submission;
  const entryRoute = (entry: Submission) =>
    `/student/${route}/submissions/${entry.id}/files`;
  const uploadKey = useRef<{ fingerprint: string; key: string }>(null);
  async function write(
    path: string,
    payload: Record<string, unknown> | FormData,
    success: string,
  ) {
    if (busy) return false;
    setBusy(true);
    setError("");
    setMessage("");
    try {
      const result = await staffWrite<Assignment>(
        `/student/${route}${path}`,
        payload,
      );
      client.setQueryData(["student", route, ""], result);
      if (!(payload instanceof FormData) && payload.action === "submit") {
        void client.invalidateQueries({
          queryKey: ["student"],
          predicate: (item) => item.queryKey[1] !== route,
        });
      }
      setMessage(success);
      return true;
    } catch (problem) {
      setError(errorText(problem));
      return false;
    } finally {
      setBusy(false);
    }
  }
  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!current) return;
    const values = new FormData(
      event.currentTarget,
      (event.nativeEvent as SubmitEvent).submitter as HTMLElement,
    );
    const action = values.get("action") === "submit" ? "submit" : "save";
    if (action === "submit" && values.get("confirm") !== "yes") {
      setError(
        "Confirm submission before sending your work to the instructor.",
      );
      return;
    }
    void write(
      "",
      {
        id: current.id,
        revision: current.revision,
        action,
        response: values.get("response"),
        repository_url: values.get("repository_url"),
        project_url: values.get("project_url"),
        ...(assignment?.code_language ? { code: values.get("code") } : {}),
      },
      action === "submit" ? "Submission received" : "Draft saved",
    );
  }
  async function upload(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!current) return;
    const form = event.currentTarget;
    const body = new FormData(form);
    const file = body.get("file") as File;
    const fingerprint = JSON.stringify([
      file.name,
      file.size,
      file.lastModified,
      file.type,
    ]);
    if (uploadKey.current?.fingerprint !== fingerprint)
      uploadKey.current = { fingerprint, key: crypto.randomUUID() };
    body.set("id", String(current.id));
    body.set("operation_key", uploadKey.current.key);
    if (await write("/files", body, "Evidence added")) {
      uploadKey.current = null;
      form.reset();
    }
  }
  return (
    <section className="content-stack">
      <QueryState
        pending={query.isPending}
        error={query.error}
        retry={() => void query.refetch()}
      />
      {assignment && (
        <>
          <p className="student-player-text">{assignment.instructions}</p>
          {assignment.approval_required && (
            <p>Instructor acceptance counts toward lesson completion.</p>
          )}
          {assignment.skills.length > 0 && (
            <p>
              Assessed skills ·{" "}
              {assignment.skills.map((item) => item.name).join(", ")}
            </p>
          )}
          {assignment.rubric.length > 0 && (
            <details className="learning-disclosure">
              <summary>Scoring rubric</summary>
              <ul className="student-list">
                {assignment.rubric.map((criterion) => (
                  <li key={criterion.id}>
                    {criterion.name} · {criterion.max_score} points
                  </li>
                ))}
              </ul>
            </details>
          )}
          {current?.status === "draft" && assignment.can_work ? (
            <div className="content-stack">
              <form
                className="content-stack"
                onSubmit={submit}
                key={current.id}
              >
                <label className="ui-field">
                  <span>Written response</span>
                  <textarea
                    className="ui-input"
                    name="response"
                    rows={5}
                    maxLength={6000}
                    defaultValue={current.response ?? ""}
                  />
                </label>
                <Field
                  id={`repository-${id}`}
                  name="repository_url"
                  label="GitHub repository URL"
                  type="url"
                  defaultValue={current.repository_url ?? ""}
                  maxLength={500}
                />
                <Field
                  id={`project-url-${id}`}
                  name="project_url"
                  label="Live project URL"
                  type="url"
                  defaultValue={current.project_url ?? ""}
                  maxLength={500}
                />
                {assignment.code_language && (
                  <div className="ui-field">
                    <label htmlFor={`code-editor-${id}`}>
                      Code editor · {assignment.code_language}
                    </label>
                    <textarea
                      id={`code-editor-${id}`}
                      className="ui-input assessment-code"
                      aria-describedby={`editor-hint-${id}`}
                      name="code"
                      rows={14}
                      maxLength={30000}
                      spellCheck={false}
                      autoCapitalize="off"
                      autoCorrect="off"
                      defaultValue={
                        current.code ?? assignment.starter_code ?? ""
                      }
                    />
                    <span className="ui-hint" id={`editor-hint-${id}`}>
                      Write and save your code for instructor review. The editor
                      stores code as text.
                    </span>
                  </div>
                )}
                <label className="check-label">
                  <input type="checkbox" name="confirm" value="yes" /> Confirm
                  final submission
                </label>
                <div className="staff-actions">
                  <Button
                    type="submit"
                    name="action"
                    value="save"
                    variant="secondary"
                    disabled={busy}
                  >
                    Save draft
                  </Button>
                  <Button
                    type="submit"
                    name="action"
                    value="submit"
                    disabled={busy}
                  >
                    Submit work
                  </Button>
                </div>
              </form>
              <form
                className="content-stack"
                onSubmit={(event) => void upload(event)}
              >
                <Field
                  id={`evidence-${id}`}
                  name="file"
                  label="Evidence file"
                  type="file"
                  accept=".png,.jpg,.jpeg,.webp,.pdf,.docx,.txt,.md"
                  required
                />
                <p className="ui-hint">
                  Up to six screenshots or documents, 10 MiB each.
                </p>
                <div>
                  <Button
                    type="submit"
                    variant="secondary"
                    disabled={busy || current.files.length >= 6}
                  >
                    Upload evidence
                  </Button>
                </div>
              </form>
              {current.files.map((file) => (
                <div className="staff-actions" key={file.id}>
                  <a
                    className="text-link"
                    href={staffDownload(`${entryRoute(current)}/${file.id}`)}
                  >
                    {file.file_name}
                  </a>
                  <Button
                    variant="quiet"
                    disabled={busy}
                    onClick={() =>
                      void write(
                        `/files/${file.id}/remove`,
                        {},
                        "Evidence removed",
                      )
                    }
                  >
                    Remove evidence
                  </Button>
                </div>
              ))}
            </div>
          ) : (
            <>
              {current && (
                <SubmissionContent entry={current} path={entryRoute(current)} />
              )}
              {(!current || current.status === "revision_requested") &&
                assignment.can_work && (
                  <div>
                    <Button
                      disabled={busy}
                      onClick={() =>
                        void write(
                          "",
                          { action: "open" },
                          current ? "Revision draft opened" : "Draft opened",
                        )
                      }
                    >
                      {current ? "Start revision" : "Start assignment"}
                    </Button>
                  </div>
                )}
              {!assignment.can_work &&
                (!current || current.status === "draft") && (
                  <p>The submission deadline has passed.</p>
                )}
            </>
          )}
          {assignment.history.map((entry) => (
            <details key={entry.id} className="learning-disclosure">
              <summary>Earlier attempt {entry.attempt_number}</summary>
              <SubmissionContent entry={entry} path={entryRoute(entry)} />
            </details>
          ))}
        </>
      )}
      {error && (
        <p role="alert" className="ui-field-error">
          {error}
        </p>
      )}
      {message && <p role="status">{message}</p>}
    </section>
  );
}

export function AssignmentCard({ row }: { row: Row }) {
  const [open, setOpen] = useState(false);
  return (
    <details
      className="learning-disclosure"
      onToggle={(event) => {
        if (event.currentTarget.open) setOpen(true);
      }}
    >
      <summary>
        {row.title}
        {row.submission_status && (
          <span>{statusLabel(row.submission_status)}</span>
        )}
      </summary>
      {open && <AssignmentWork id={row.id} />}
    </details>
  );
}
