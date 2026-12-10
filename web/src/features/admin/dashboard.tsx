"use client";

import Link from "next/link";
import { Card, DataTable } from "@/components/ui/data";
import { Feedback, useStaffRead } from "./shared";

type Dashboard = {
  students: number;
  active_students: number;
  inactive_students: number;
  enrollments: number;
  completed_enrollments: number;
  published_courses: number;
  pending_assignments: number;
  revenue: { currency: string; net: string }[];
  automation: { total: number; processed: number; failed_deliveries: number };
  activity: {
    id: number;
    action: string;
    actor: string | null;
    subject_type: string;
    subject_identifier: string;
    created_at: string;
  }[];
};

export function AdminDashboard() {
  const { data, error, loading } = useStaffRead<Dashboard>("/admin/dashboard");
  const metrics = data
    ? [
        ["Total students", data.students],
        ["Active students · 30 days", data.active_students],
        ["Inactive students · 30 days", data.inactive_students],
        ["Enrollments", data.enrollments],
        ["Published courses", data.published_courses],
        [
          "Course completion",
          data.enrollments
            ? `${Math.round((data.completed_enrollments / data.enrollments) * 100)}%`
            : "—",
        ],
        ["Pending assignments", data.pending_assignments],
      ]
    : [];
  return (
    <div className="content-stack">
      <h1 id="overview" className="page-title">
        Academy operations
      </h1>
      <nav className="staff-actions" aria-label="Admin quick links">
        <Link href="/admin/courses/" className="ui-button ui-button--primary">
          Course builder
        </Link>
        <Link href="/admin/users/" className="ui-button ui-button--secondary">
          Manage users
        </Link>
        <Link
          href="/admin/operations/"
          className="ui-button ui-button--secondary"
        >
          Operations
        </Link>
        <Link
          href="/admin/automation/"
          className="ui-button ui-button--secondary"
        >
          Automation
        </Link>
      </nav>
      <Feedback error={error} />
      {loading && <p role="status">Loading dashboard…</p>}
      {data && (
        <>
          <dl className="admin-metrics">
            {metrics.map(([label, value]) => (
              <div key={label}>
                <dt>{label}</dt>
                <dd>{value}</dd>
              </div>
            ))}
          </dl>
          <div className="staff-grid">
            <Card>
              <h2>Net revenue</h2>
              {data.revenue.length ? (
                <ul>
                  {data.revenue.map((row) => (
                    <li key={row.currency}>
                      {row.currency}{" "}
                      {Number(row.net).toLocaleString(undefined, {
                        minimumFractionDigits: 2,
                      })}
                    </li>
                  ))}
                </ul>
              ) : (
                <p>No captured payments.</p>
              )}
            </Card>
            <Card>
              <h2>Automation status</h2>
              <p>
                {data.automation.processed} processed ·{" "}
                {data.automation.total - data.automation.processed} pending
              </p>
              <p>
                {data.automation.failed_deliveries} failed webhook deliveries
              </p>
            </Card>
          </div>
          <Card>
            <h2>Recent activity</h2>
            {data.activity.length ? (
              <DataTable
                caption="Recent activity"
                columns={["Action", "Actor", "Record", "Time"]}
                rows={data.activity.map((row) => ({
                  id: String(row.id),
                  cells: [
                    row.action,
                    row.actor ?? "System",
                    `${row.subject_type} #${row.subject_identifier}`,
                    row.created_at,
                  ],
                }))}
              />
            ) : (
              <p>No activity recorded.</p>
            )}
          </Card>
        </>
      )}
    </div>
  );
}
