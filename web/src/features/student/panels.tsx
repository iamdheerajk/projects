"use client";

import { useState, type FormEvent } from "react";
import Link from "next/link";
import { Button } from "@/components/ui/controls";
import { Card, State } from "@/components/ui/data";
import {
  dateTime,
  failure,
  links,
  QueryState,
  StudentPager,
  useStudent,
  useStudentMutation,
  type Page,
  type Row,
} from "./data";

export const panelTitles = {
  assignments: "Assignments",
  projects: "Projects",
  career: "Career Studio",
  skills: "My Skills",
  certificates: "Certificates",
  notifications: "Notifications",
};
type Panel = keyof typeof panelTitles;

function Assignment({ row }: { row: Row }) {
  const submit = useStudentMutation<unknown>();
  function send(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    submit.mutate({
      path: `assignments/${row.id}/submit`,
      values: { response: new FormData(event.currentTarget).get("response") },
    });
  }

  return (
    <Card className="content-stack">
      <h3>{row.title}</h3>
      <p className="ui-hint">
        {row.course_title}
        {row.due_at ? ` · Due ${dateTime(row.due_at)}` : ""}
      </p>
      <p className="whitespace-pre-wrap">{row.instructions}</p>
      {row.submission_status || submit.isSuccess ? (
        <div>
          <p role="status">
            {row.submission_status === "reviewed" ? "Reviewed" : "Submitted"}
          </p>
          {row.score != null && <p>Score: {row.score} / 100</p>}
          {row.feedback && (
            <p className="whitespace-pre-wrap">{row.feedback}</p>
          )}
        </div>
      ) : (
        <form className="marketing-form" onSubmit={send}>
          <label className="ui-field">
            Your submission
            <textarea
              className="ui-input"
              name="response"
              maxLength={6000}
              rows={5}
              required
            />
          </label>
          <Button type="submit" disabled={submit.isPending}>
            Submit assignment
          </Button>
          {submit.error && (
            <p className="ui-field-error" role="alert">
              {failure(submit.error)}
            </p>
          )}
        </form>
      )}
    </Card>
  );
}

function Entry({
  row,
  panel,
}: {
  row: Row;
  panel: Exclude<Panel, "assignments">;
}) {
  const read = useStudentMutation<unknown>();
  return (
    <Card className="content-stack">
      <h3>{row.title}</h3>
      {row.description && (
        <p className="whitespace-pre-wrap">{row.description}</p>
      )}
      {row.body && <p className="whitespace-pre-wrap">{row.body}</p>}
      {row.serial && <p>Certificate serial: {row.serial}</p>}
      {panel === "notifications" && (
        <>
          {row.created_at && (
            <p className="ui-hint">
              {dateTime(row.created_at)} · {row.read_at ? "Read" : "Unread"}
            </p>
          )}
          {!row.read_at && (
            <div>
              <Button
                variant="secondary"
                disabled={read.isPending}
                onClick={() =>
                  read.mutate({ path: `notifications/${row.id}/read` })
                }
              >
                Mark as read
              </Button>
            </div>
          )}
          {read.error && (
            <p className="ui-field-error" role="alert">
              {failure(read.error)}
            </p>
          )}
        </>
      )}
      {panel === "projects" && (
        <Link href="/projects/" className="text-link">
          How project opportunities work
        </Link>
      )}
    </Card>
  );
}

export function StudentPanel({ panel }: { panel: Panel }) {
  const [page, setPage] = useState(1);
  const query = useStudent<{ entries: Page<Row> }>(
    `panels/${panel}`,
    `?page=${page}`,
  );
  const records = query.data?.entries;
  return (
    <div className="student-stack">
      <h1 className="page-title">{panelTitles[panel]}</h1>
      <QueryState
        pending={query.isPending}
        error={query.error}
        retry={() => void query.refetch()}
      />
      {records && !query.error && (
        <>
          {records.data.length ? (
            <div className="content-stack">
              {records.data.map((row) =>
                panel === "assignments" ? (
                  <Assignment key={row.id} row={row} />
                ) : (
                  <Entry key={row.id} row={row} panel={panel} />
                ),
              )}
            </div>
          ) : (
            <State
              title={`No ${panel === "career" ? "career updates" : panel} yet`}
              action={
                panel === "assignments" ? (
                  <Link href={links.library} className="inline-cta">
                    Open My Learning
                  </Link>
                ) : undefined
              }
            >
              New records will appear here when available.
            </State>
          )}
          <StudentPager page={records} change={setPage} />
        </>
      )}
    </div>
  );
}
