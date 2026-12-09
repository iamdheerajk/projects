"use client";

import { useState } from "react";
import { Button, Dropdown, Field } from "@/components/ui/controls";
import { Card, DataTable } from "@/components/ui/data";
import {
  Confirm,
  Feedback,
  Pager,
  StaffForm,
  useStaffAction,
  useStaffRead,
  type Page,
} from "./shared";

const roles = [
  "student",
  "instructor",
  "mentor",
  "admin",
  "project-manager",
  "project-provider",
  "super-admin",
];
type User = {
  id: number;
  name: string;
  email: string;
  email_verified_at: string | null;
  suspended_at: string | null;
  user_roles?: { role: { slug: string } }[];
};
type Details = {
  user: User;
  profile: { display_name: string; timezone: string; locale: string } | null;
  roles: { slug: string; expires_at: string | null }[];
  audit: {
    id: number;
    action: string;
    actor_id: number | null;
    created_at: string;
  }[];
};

function status(user: User) {
  return user.suspended_at
    ? "Suspended"
    : user.email_verified_at
      ? "Active"
      : "Unverified";
}

function UserDetails({
  id,
  close,
  refresh,
}: {
  id: number;
  close: () => void;
  refresh: () => void;
}) {
  const current = useStaffRead<Details>(`/admin/users/${id}`);
  const action = useStaffAction();
  const [operation, setOperation] = useState("grant");
  const data = current.data;
  return (
    <Card className="content-stack">
      <div className="staff-actions">
        <h2>User details</h2>
        <Button variant="quiet" onClick={close}>
          Close details
        </Button>
      </div>
      <Feedback
        error={current.error || action.error}
        message={action.message}
      />
      {current.loading && <p role="status">Loading account…</p>}
      {data && (
        <>
          <p>
            <strong>{data.user.name}</strong> · {data.user.email} ·{" "}
            {status(data.user)}
          </p>
          {data.profile && (
            <p>
              Profile: {data.profile.display_name} · {data.profile.locale} ·{" "}
              {data.profile.timezone}
            </p>
          )}
          <p>
            Roles:{" "}
            {data.roles
              .map((role) =>
                role.expires_at
                  ? `${role.slug} (until ${role.expires_at})`
                  : role.slug,
              )
              .join(", ") || "None"}
          </p>
          <StaffForm
            label="Apply account action"
            disabled={action.busy}
            onSave={(form) =>
              void action.run(
                `/admin/users/${id}`,
                Object.fromEntries(form),
                () => {
                  current.reload();
                  refresh();
                },
              )
            }
          >
            <Dropdown
              id="user-operation"
              name="operation"
              label="Account action"
              value={operation}
              onChange={(event) => setOperation(event.target.value)}
            >
              <option value="grant">Grant role</option>
              <option value="revoke">Revoke role</option>
              <option value="suspend">Suspend account</option>
              <option value="restore">Restore account</option>
            </Dropdown>
            {["grant", "revoke"].includes(operation) && (
              <Dropdown id="user-role" name="role" label="Role" required>
                {roles
                  .filter((role) => role !== "super-admin")
                  .map((role) => (
                    <option key={role}>{role}</option>
                  ))}
              </Dropdown>
            )}
            <Confirm>Confirm this account change.</Confirm>
          </StaffForm>
          <h3>Audit history</h3>
          {data.audit.length ? (
            <DataTable
              caption="Account audit history"
              columns={["Action", "Actor ID", "Date"]}
              rows={data.audit.map((row) => ({
                id: String(row.id),
                cells: [row.action, row.actor_id ?? "System", row.created_at],
              }))}
            />
          ) : (
            <p>No audit events.</p>
          )}
        </>
      )}
    </Card>
  );
}

export function AdminUsers() {
  const [filters, setFilters] = useState("");
  const [page, setPage] = useState(1);
  const [selected, setSelected] = useState<number>();
  const list = useStaffRead<Page<User>>(`/admin/users?page=${page}${filters}`);
  return (
    <div className="content-stack">
      <h1 className="page-title">People</h1>
      <Card>
        <StaffForm
          label="Apply filters"
          onSave={(form) => {
            setPage(1);
            setSelected(undefined);
            setFilters(
              "&" +
                new URLSearchParams(
                  [...form.entries()].map(([key, value]) => [
                    key,
                    String(value),
                  ]),
                ).toString(),
            );
          }}
        >
          <Field
            id="user-search"
            name="q"
            label="Search name or email"
            type="search"
          />
          <Dropdown id="role-filter" name="role" label="Role">
            <option value="">All roles</option>
            {roles.map((role) => (
              <option key={role}>{role}</option>
            ))}
          </Dropdown>
          <Dropdown id="status-filter" name="status" label="Account status">
            <option value="">All statuses</option>
            <option value="active">Active</option>
            <option value="suspended">Suspended</option>
            <option value="unverified">Unverified</option>
          </Dropdown>
        </StaffForm>
      </Card>
      <Feedback error={list.error} />
      {list.loading && <p role="status">Loading users…</p>}
      {list.data && (
        <Card className="content-stack">
          {list.data.data.length ? (
            <DataTable
              caption="Academy users"
              columns={["Name", "Email", "Roles", "Status", "Details"]}
              rows={list.data.data.map((user) => ({
                id: String(user.id),
                cells: [
                  user.name,
                  user.email,
                  user.user_roles?.map((row) => row.role.slug).join(", ") ||
                    "—",
                  status(user),
                  <Button
                    variant="quiet"
                    onClick={() => setSelected(user.id)}
                    key={user.id}
                    aria-label={`View ${user.name}`}
                  >
                    View
                  </Button>,
                ],
              }))}
            />
          ) : (
            <p>No users match these filters.</p>
          )}
          <Pager page={list.data} change={setPage} />
        </Card>
      )}
      {selected !== undefined && (
        <UserDetails
          key={selected}
          id={selected}
          close={() => setSelected(undefined)}
          refresh={list.reload}
        />
      )}
    </div>
  );
}
