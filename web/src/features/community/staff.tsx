"use client";
import { useState, useEffect, useCallback } from "react";
import {
  staffRead,
  staffWrite,
} from "@/features/marketing/services/public-api";
type Queue = {
  admin: boolean;
  reports: { id: number; body: string }[];
  students: {
    name: string;
    id: number;
    courses: {
      title: string;
      status: string;
      revision_requests: number;
      completed_lessons: number;
    }[];
  }[];
};
export function CommunityStaff() {
  const [data, setData] = useState<Queue | null>(null),
    [status, setStatus] = useState("");
  const path = "/community/staff";
  const load = useCallback(
    () =>
      staffRead<Queue>(path)
        .then(setData)
        .catch(() => setStatus("Could not load the workspace.")),
    [],
  );
  useEffect(() => {
    void load();
  }, [load]);
  function form(action: string, label: string, fields: string[], id?: number) {
    return (
      <form
        className="marketing-form"
        onSubmit={async (e) => {
          e.preventDefault();
          const form = e.currentTarget;
          if (action === "hide" && !confirm("Hide this content?")) return;
          try {
            await staffWrite(path, {
              action,
              id,
              ...Object.fromEntries(new FormData(form)),
            });
            form.reset();
            await load();
            setStatus("Saved.");
          } catch {
            setStatus("Could not save. Check the fields and your access.");
          }
        }}
      >
        {fields.map((f) => (
          <label key={f}>
            {
              {
                mentor: "Mentor ID",
                id: "Student ID",
                body: label,
                course: "Course ID",
              }[f as "mentor"]
            }
            <input name={f} required type={f === "body" ? "text" : "number"} />
          </label>
        ))}
        <button>{label}</button>
      </form>
    );
  }
  return (
    <section className="content-stack">
      <h1>{data?.admin ? "Community administration" : "Mentorship"}</h1>
      <p role="status">{status}</p>
      {data?.admin ? (
        <>
          {form("assign", "Assign mentor", ["mentor", "id"])}
          {form("announce", "Send important announcement", ["course", "body"])}
          <h2>Reported content</h2>
          {data.reports.map((r) => (
            <article key={r.id}>
              <p>{r.body}</p>
              {form("hide", "Hide post", [], r.id)}
              {form("dismiss", "Dismiss report", [], r.id)}
            </article>
          ))}
        </>
      ) : (
        data && (
          <>
            {form("profile", "Save mentor introduction", ["body"])}
            <h2>Assigned learners</h2>
            {data.students.map((s) => (
              <article key={s.id}>
                <h3>{s.name}</h3>
                {s.courses.map((c) => (
                  <p key={c.title}>
                    {c.title} · {c.status} · {c.completed_lessons} lessons
                    completed · {c.revision_requests} assignments awaiting
                    revision
                  </p>
                ))}
                {form(
                  "feedback",
                  "Send feedback and recommended next action",
                  ["body"],
                  s.id,
                )}
              </article>
            ))}
          </>
        )
      )}
    </section>
  );
}
