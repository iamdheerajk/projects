"use client";

import { useState } from "react";
import Link from "next/link";
import { Button } from "@/components/ui/controls";
import { AssignmentCard } from "@/features/assessment/assignment";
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

export function DeclareSkill() {
  const [skillId, setSkillId] = useState(0);
  const options = useStudent<{ id: number; name: string }[]>("skills/options");
  const action = useStudentMutation<{ recorded: boolean }>();
  return (
    <Card className="content-stack">
      <h2>Declare a skill</h2>
      <label className="ui-field">
        <span>Skill</span>
        <select
          className="ui-input"
          value={skillId}
          onChange={(event) => setSkillId(Number(event.target.value))}
        >
          <option value={0}>Choose a skill</option>
          {options.data?.map((skill) => (
            <option key={skill.id} value={skill.id}>
              {skill.name}
            </option>
          ))}
        </select>
      </label>
      <div>
        <Button
          disabled={!skillId || action.isPending}
          onClick={() =>
            action.mutate({
              path: "skills/self-declare",
              values: { skill_id: skillId },
            })
          }
        >
          Add self-declared skill
        </Button>
      </div>
      {action.isSuccess && <p role="status">Skill added</p>}
      {(action.error || options.error) && (
        <p role="alert">{failure(action.error ?? options.error)}</p>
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
      {panel === "skills" && (
        <p className="ui-hint">
          {row.level === "verified"
            ? "Verified by instructor"
            : row.level === "assessed"
              ? "Assessed"
              : "Self-declared"}
        </p>
      )}
      {row.description && (
        <p className="whitespace-pre-wrap">{row.description}</p>
      )}
      {row.kind === "internship" && (
        <p className="ui-hint">Internship opportunity</p>
      )}
      {row.body && <p className="whitespace-pre-wrap">{row.body}</p>}
      {row.serial && <p>Certificate serial: {row.serial}</p>}
      {panel === "notifications" && (
        <>
          {row.type === "learning_recovery" && (
            <Link className="inline-cta" href={links.progress}>
              Open learning progress
            </Link>
          )}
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

export function StudentPanel({
  panel,
  legacy = false,
}: {
  panel: Panel;
  legacy?: boolean;
}) {
  const [page, setPage] = useState(1);
  const query = useStudent<{ entries: Page<Row> }>(
    `panels/${panel}`,
    `?page=${page}${legacy ? "&legacy=1" : ""}`,
  );
  const records = query.data?.entries;
  return (
    <div className="student-stack">
      <h1 className="page-title">
        {legacy ? "Previously published projects" : panelTitles[panel]}
      </h1>
      {panel === "skills" && <DeclareSkill />}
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
                  <AssignmentCard
                    key={`${row.kind ?? panel}:${row.id}`}
                    row={row}
                  />
                ) : (
                  <Entry
                    key={`${row.kind ?? panel}:${row.id}`}
                    row={row}
                    panel={panel}
                  />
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
