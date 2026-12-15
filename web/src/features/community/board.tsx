"use client";
import { useEffect, useState } from "react";
import {
  useStudent,
  useStudentMutation,
  QueryState,
  StudentPager,
  type Page,
  failure,
} from "@/features/student/data";
type Post = { id: number; body: string; category: string; helpful: number };
export function Board() {
  const courses =
      useStudent<{ id: number; title: string }[]>("community/courses"),
    mentor = useStudent<{ name: string; bio: string }[]>("community/mentor"),
    tickets =
      useStudent<
        { id: number; subject: string; status: string; reply: string }[]
      >("community/tickets");
  const [chosen, setCourse] = useState(0);
  const course = chosen || courses.data?.[0]?.id;
  const write = useStudentMutation();
  return (
    <section className="content-stack">
      <h1>Community and support</h1>
      <p>
        Ask specific questions, credit others and keep contact details and
        private submissions out of discussions.
      </p>
      <QueryState
        pending={courses.isPending}
        error={courses.error}
        retry={courses.refetch}
      />
      {course ? (
        <>
          <label>
            Course{" "}
            <select value={course} onChange={(e) => setCourse(+e.target.value)}>
              {courses.data?.map((c) => (
                <option key={c.id} value={c.id}>
                  {c.title}
                </option>
              ))}
            </select>
          </label>
          <Discussion key={course} course={course} />
        </>
      ) : (
        <p>No accessible courses.</p>
      )}
      <h2>Your mentor</h2>
      {mentor.data?.map((m) => (
        <p key={m.name}>
          {m.name} · {m.bio}
        </p>
      ))}
      <h2>Private support tickets</h2>
      <form
        className="marketing-form"
        onSubmit={(e) => {
          e.preventDefault();
          write.mutate({
            path: "community/tickets",
            values: Object.fromEntries(new FormData(e.currentTarget)),
          });
        }}
      >
        <label>
          Issue or assignment subject
          <input name="subject" required />
        </label>
        <label>
          Details
          <textarea required name="body" />
        </label>
        <button disabled={write.isPending}>Open ticket</button>
      </form>
      {write.error && <p role="alert">{failure(write.error)}</p>}
      {tickets.data?.map((t) => (
        <p key={t.id}>
          #{t.id} {t.subject} · {t.status} {t.reply}
        </p>
      ))}
    </section>
  );
}
function Discussion({ course }: { course: number }) {
  const [thread, setThread] = useState<Post | null>(null),
    [search, setSearch] = useState(""),
    [page, setPage] = useState(1),
    [saved, setSaved] = useState(false);
  const path = "community/" + course,
    q = useStudent<Page<Post>>(
      path,
      "?" +
        new URLSearchParams({
          thread: String(thread?.id ?? 0),
          search,
          saved: saved ? "1" : "0",
          page: String(page),
        }),
    );
  const write = useStudentMutation();
  const { refetch } = q;
  useEffect(() => {
    const t = setInterval(() => {
      if (!document.hidden) void refetch();
    }, 45000);
    return () => clearInterval(t);
  }, [refetch]);
  function action(a: string, id: number) {
    write.mutate({ path, values: { action: a, id } });
  }
  return (
    <section className="content-stack">
      <h2>{thread ? thread.body : "Course discussions"}</h2>
      {thread ? (
        <button
          onClick={() => {
            setThread(null);
            setPage(1);
          }}
        >
          Back to discussions
        </button>
      ) : (
        <>
          <label>
            Search discussions{" "}
            <input
              value={search}
              onChange={(e) => {
                setSearch(e.target.value);
                setPage(1);
              }}
            />
          </label>
          <label>
            <input
              type="checkbox"
              checked={saved}
              onChange={(e) => {
                setSaved(e.target.checked);
                setPage(1);
              }}
            />{" "}
            Bookmarked discussions
          </label>
        </>
      )}
      <form
        className="marketing-form"
        onSubmit={(e) => {
          e.preventDefault();
          const form = e.currentTarget;
          write.mutate(
            {
              path,
              values: {
                ...Object.fromEntries(new FormData(form)),
                action: thread ? "reply" : "post",
                id: thread?.id,
              },
            },
            { onSuccess: () => form.reset() },
          );
        }}
      >
        {!thread && (
          <label>
            Category
            <select name="category">
              {[
                "Discussion",
                "Technical question",
                "Assignment clarification",
              ].map((c) => (
                <option key={c}>{c}</option>
              ))}
            </select>
          </label>
        )}
        <label>
          {thread ? "Your answer" : "Start a discussion"}
          <textarea name="body" required maxLength={3000} />
        </label>
        <button disabled={write.isPending}>Post</button>
      </form>
      <QueryState pending={q.isPending} error={q.error} retry={refetch} />
      {write.error && <p role="alert">{failure(write.error)}</p>}
      {q.data?.data.map((p) => (
        <article className="card content-stack" key={p.id}>
          <strong>
            {p.category}
            {p.helpful ? " · Helpful answer" : ""}
          </strong>
          <p>{p.body}</p>
          <div className="staff-actions">
            {!thread ? (
              <>
                <button
                  onClick={() => {
                    setThread(p);
                    setPage(1);
                    setSaved(false);
                    setSearch("");
                  }}
                >
                  Read answers
                </button>
                <button
                  onClick={() =>
                    action(saved ? "unbookmark" : "bookmark", p.id)
                  }
                >
                  {saved ? "Remove bookmark" : "Bookmark"}
                </button>
              </>
            ) : (
              <button onClick={() => action("helpful", p.id)}>
                Mark helpful
              </button>
            )}
            <button onClick={() => action("report", p.id)}>Report</button>
            <button
              onClick={() => {
                if (confirm("Block this author?")) action("block", p.id);
              }}
            >
              Block author
            </button>
          </div>
        </article>
      ))}
      {q.data && <StudentPager page={q.data} change={setPage} />}
    </section>
  );
}
