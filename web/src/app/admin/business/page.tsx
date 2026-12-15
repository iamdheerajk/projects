"use client";
import Link from "next/link";
import { useEffect, useState } from "react";
import {
  staffRead,
  staffWrite,
} from "@/features/marketing/services/public-api";
type Row = {
  group: string;
  metric: string;
  definition: string;
  value: number | string | null;
};
type Report = { rows: Row[]; courses: { id: number; title: string }[] };
type Lead = {
  id: number;
  email: string;
  message: string;
  attribution: string | Record<string, string>;
  crm_status: string;
  follow_up_at: string | null;
};
function csv(rows: Row[]) {
  const cell = (v: unknown) => {
    const s = String(v ?? "");
    return (
      '"' + (/^[\s]*[=+@-]/.test(s) ? "'" : "") + s.replaceAll('"', '""') + '"'
    );
  };
  const data = [
    ["Group", "Metric", "Value", "Definition"],
    ...rows.map((r) => [r.group, r.metric, r.value, r.definition]),
  ]
    .map((row) => row.map(cell).join(","))
    .join("\r\n");
  const url = URL.createObjectURL(
    new Blob([data], { type: "text/csv;charset=utf-8" }),
  );
  const a = document.createElement("a");
  a.href = url;
  a.download = "academy-report.csv";
  a.click();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}
export default function Business() {
  const today = new Date().toISOString().slice(0, 10);
  const [filters, setFilters] = useState(
      "from=" + today.slice(0, 8) + "01&to=" + today,
    ),
    [report, setReport] = useState<Report | null>(null),
    [error, setError] = useState("");
  useEffect(() => {
    let current = true;
    staffRead<Report>("/admin/business?" + filters)
      .then((v) => {
        if (current) setReport(v);
      })
      .catch(() => {
        if (current)
          setError(
            "Could not load report. Check the date range and try again.",
          );
      });
    return () => {
      current = false;
    };
  }, [filters]);
  return (
    <div className="content-stack">
      <h1>Business intelligence</h1>
      <form
        className="marketing-form"
        onSubmit={(e) => {
          e.preventDefault();
          const f = new FormData(e.currentTarget);
          setFilters(
            new URLSearchParams(
              f as unknown as Record<string, string>,
            ).toString(),
          );
          setError("");
        }}
      >
        <label>
          From (UTC)
          <input
            type="date"
            name="from"
            defaultValue={today.slice(0, 8) + "01"}
            required
          />
        </label>
        <label>
          Through (UTC)
          <input
            type="date"
            name="to"
            defaultValue={today}
            max={today}
            required
          />
        </label>
        <label>
          Course
          <select name="course">
            <option value="">All courses</option>
            {report?.courses.map((c) => (
              <option key={c.id} value={c.id}>
                {c.title}
              </option>
            ))}
          </select>
        </label>
        <button>Apply filters</button>
      </form>
      {error ? (
        <p role="alert">{error}</p>
      ) : report ? (
        <>
          <button onClick={() => csv(report.rows)}>
            Download aggregate CSV
          </button>
          {Array.from(new Set(report.rows.map((r) => r.group))).map((g) => (
            <section className="card" key={g}>
              <h2>{g}</h2>
              <table>
                <thead>
                  <tr>
                    <th>Metric</th>
                    <th>Value</th>
                    <th>Definition</th>
                  </tr>
                </thead>
                <tbody>
                  {report.rows
                    .filter((r) => r.group === g)
                    .map((r, i) => (
                      <tr key={i}>
                        <th>{r.metric}</th>
                        <td>
                          {r.value ?? "No denominator"}
                          {r.value !== null &&
                            (r.metric.includes("(%)") ||
                              g === "Enrollment cohorts") && (
                              <meter
                                aria-label={r.metric}
                                min={0}
                                max={100}
                                value={Number(r.value)}
                              />
                            )}
                        </td>
                        <td>{r.definition}</td>
                      </tr>
                    ))}
                </tbody>
              </table>
            </section>
          ))}
        </>
      ) : (
        <p>Loading report…</p>
      )}
      <CRM />
    </div>
  );
}
function CRM() {
  const [query, setQuery] = useState(""),
    [page, setPage] = useState(1),
    [version, setVersion] = useState(0),
    [rows, setRows] = useState<Lead[]>([]),
    [last, setLast] = useState(1),
    [msg, setMsg] = useState("");
  useEffect(() => {
    let live = true;
    staffRead<{ data: Lead[]; last_page: number }>(
      "/admin/business/enquiries?page=" + page + "&" + query,
    )
      .then((v) => {
        if (live) {
          setRows(v.data);
          setLast(v.last_page);
        }
      })
      .catch(() => {
        if (live) setMsg("Could not load enquiries.");
      });
    return () => {
      live = false;
    };
  }, [page, query, version]);
  const states = ["new", "contacted", "qualified", "closed"];
  return (
    <section className="content-stack">
      <h2>Marketing CRM</h2>
      <Link href="/admin/automation/">
        Manage campaigns and audience segments
      </Link>
      <form
        className="marketing-form"
        onSubmit={(e) => {
          e.preventDefault();
          setPage(1);
          setQuery(
            new URLSearchParams(
              new FormData(e.currentTarget) as unknown as Record<
                string,
                string
              >,
            ).toString(),
          );
        }}
      >
        <label>
          Source
          <input name="source" />
        </label>
        <label>
          Status
          <select name="status">
            <option value="">All</option>
            {states.map((s) => (
              <option key={s}>{s}</option>
            ))}
          </select>
        </label>
        <label>
          <input type="checkbox" value="1" name="due" /> Due for follow-up
        </label>
        <button>Find enquiries</button>
      </form>
      <p role="status">{msg}</p>
      {rows.map((l) => {
        const tags =
          typeof l.attribution === "string"
            ? JSON.parse(l.attribution)
            : l.attribution;
        return (
          <form
            key={l.id}
            className="marketing-form"
            onSubmit={async (e) => {
              e.preventDefault();
              const f = new FormData(e.currentTarget);
              const date = String(f.get("follow_up_at") || "");
              try {
                await staffWrite("/admin/business/enquiries/" + l.id, {
                  crm_status: f.get("crm_status"),
                  follow_up_at: date ? date.replace("T", " ") + ":00" : null,
                });
                setMsg("Follow-up saved.");
                setVersion((v) => v + 1);
              } catch {
                setMsg("Could not save follow-up.");
              }
            }}
          >
            <h3>{l.email}</h3>
            <p>{l.message}</p>
            <p>
              {tags?.utm_source ?? "Direct or unknown"} ·{" "}
              {tags?.utm_campaign ?? "No campaign"} ·{" "}
              {tags?.ref ?? "No referral"}
            </p>
            <label>
              Enquiry status
              <select name="crm_status" defaultValue={l.crm_status}>
                {states.map((s) => (
                  <option key={s}>{s}</option>
                ))}
              </select>
            </label>
            <label>
              Follow-up (UTC)
              <input
                type="datetime-local"
                name="follow_up_at"
                defaultValue={l.follow_up_at?.replace(" ", "T").slice(0, 16)}
              />
            </label>
            <button>Save enquiry</button>
          </form>
        );
      })}
      <div>
        <button disabled={page <= 1} onClick={() => setPage(page - 1)}>
          Previous
        </button>{" "}
        Page {page} of {last}{" "}
        <button disabled={page >= last} onClick={() => setPage(page + 1)}>
          Next
        </button>
      </div>
    </section>
  );
}
