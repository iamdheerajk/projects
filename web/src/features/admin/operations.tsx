"use client";

import { useState, type ReactNode } from "react";
import { Button, Dropdown, Field } from "@/components/ui/controls";
import { Card, DataTable } from "@/components/ui/data";
import { staffDownload } from "@/features/marketing/services/public-api";
import {
  Confirm,
  Feedback,
  Pager,
  StaffForm,
  TextArea,
  useStaffAction,
  useStaffRead,
  type Page,
} from "./shared";

const resources = [
  "enrollments",
  "orders",
  "payments",
  "announcements",
  "assessments",
  "certificates",
  "video-assets",
  "settings",
  "categories",
  "skills",
] as const;
type Resource = (typeof resources)[number];
type Cell = string | number | boolean | null;
type RecordRow = { id: number } & Record<string, Cell>;
const labels: Record<Resource, string> = {
  enrollments: "Enrollments",
  orders: "Orders",
  payments: "Payments",
  announcements: "Announcements",
  assessments: "Assessments",
  certificates: "Certificates",
  "video-assets": "Video assets",
  settings: "Application settings",
  categories: "Categories",
  skills: "Skills",
};
const fields: Record<Resource, string[]> = {
  enrollments: ["id", "user_id", "course_id", "status", "enrolled_at"],
  orders: ["id", "user_id", "status", "currency", "total"],
  payments: ["id", "order_id", "provider", "external_id", "amount", "status"],
  announcements: ["id", "title", "published_at", "expires_at"],
  assessments: [
    "id",
    "assignment_title",
    "enrollment_id",
    "attempt_number",
    "status",
    "submitted_at",
  ],
  certificates: ["id", "user_id", "course_id", "serial", "revoked_at"],
  "video-assets": ["id", "duration_seconds", "status"],
  settings: ["key", "value", "updated_at"],
  categories: ["id", "name", "slug"],
  skills: ["id", "name", "slug"],
};

function Mutation({
  resource,
  row,
  onSaved,
}: {
  resource: Resource;
  row?: RecordRow;
  onSaved: () => void;
}) {
  const [operation, setOperation] = useState(
    resource === "announcements"
      ? "save"
      : resource === "certificates"
        ? row
          ? "revoke"
          : "issue"
        : resource === "enrollments"
          ? row
            ? "cancel"
            : "enroll"
          : resource === "orders"
            ? "cancel"
            : "",
  );
  const action = useStaffAction();
  const id = `${resource}-${row?.id ?? "new"}`;
  const submit = (form: FormData) => {
    if (resource === "video-assets") {
      void action.run("/admin/videos", form, onSaved);
      return;
    }
    void action.run(
      `/admin/records/${resource}`,
      {
        ...Object.fromEntries(form),
        ...(operation ? { operation } : {}),
        ...(row ? { id: row.id } : {}),
      },
      onSaved,
    );
  };

  let inputs: ReactNode;
  switch (resource) {
    case "enrollments":
      inputs = row ? (
        <Confirm>Cancel this enrollment.</Confirm>
      ) : (
        <>
          <Field
            id={`${id}-user`}
            name="user_id"
            label="Student ID"
            type="number"
            min={1}
            required
          />
          <Field
            id={`${id}-course`}
            name="course_id"
            label="Published course ID"
            type="number"
            min={1}
            required
          />
        </>
      );
      break;
    case "orders":
      inputs = <Confirm>Cancel this pending order.</Confirm>;
      break;
    case "announcements":
      inputs = (
        <>
          {row && (
            <Dropdown
              id={`${id}-action`}
              label="Announcement action"
              value={operation}
              onChange={(event) => setOperation(event.target.value)}
            >
              <option value="save">Edit content</option>
              <option value="publish">Publish</option>
              <option value="archive">Archive</option>
            </Dropdown>
          )}
          {operation === "save" ? (
            <>
              <Field
                id={`${id}-title`}
                name="title"
                label="Title"
                defaultValue={String(row?.title ?? "")}
                required
              />
              <TextArea
                name="body"
                label="Announcement"
                value={String(row?.body ?? "")}
                required
              />
            </>
          ) : (
            <Confirm>Confirm this announcement visibility change.</Confirm>
          )}
        </>
      );
      break;
    case "assessments":
      inputs = (
        <>
          {row?.instructions && (
            <p className="whitespace-pre-wrap">{row.instructions}</p>
          )}
          {row?.response && (
            <div>
              <strong>Learner submission</strong>
              <p className="whitespace-pre-wrap">{row.response}</p>
            </div>
          )}
          <Field
            id={`${id}-score`}
            name="score"
            label="Score out of 100"
            type="number"
            min={0}
            max={100}
            step="0.01"
            required
          />
          <TextArea label="Review feedback" name="feedback" required />
        </>
      );
      break;
    case "certificates":
      inputs = row ? (
        <Confirm>Revoke this certificate.</Confirm>
      ) : (
        <Field
          id={`${id}-enrollment`}
          name="id"
          label="Completed enrollment ID"
          type="number"
          min={1}
          required
        />
      );
      break;
    case "video-assets":
      inputs = (
        <>
          <Field
            id={`${id}-file`}
            name="file"
            label="MP4 or WebM video"
            type="file"
            accept="video/mp4,video/webm"
            required
          />
          <Field
            id={`${id}-duration`}
            name="duration_seconds"
            label="Duration in seconds (optional)"
            type="number"
            min={1}
            max={86400}
          />
        </>
      );
      break;
    case "settings":
      inputs = (
        <>
          <Dropdown
            id={`${id}-key`}
            name="key"
            label="Setting"
            defaultValue={String(row?.key ?? "support_email")}
          >
            <option value="support_email">Support email</option>
            <option value="course_help_text">Course help text</option>
            <option value="contact_message">Contact message</option>
          </Dropdown>
          <Field
            id={`${id}-value`}
            name="value"
            label="Value"
            defaultValue={row ? settingValue(row.value) : ""}
            maxLength={1000}
            required
          />
        </>
      );
      break;
    case "categories":
    case "skills":
      inputs = (
        <>
          <Field
            id={`${id}-name`}
            name="name"
            label="Name"
            maxLength={100}
            required
          />
          <Field
            id={`${id}-slug`}
            name="slug"
            label="Slug"
            maxLength={100}
            required
          />
        </>
      );
      break;
    default:
      return null;
  }
  return (
    <div className="content-stack">
      <StaffForm
        label={operation === "cancel" ? "Cancel record" : "Save changes"}
        disabled={action.busy}
        onSave={submit}
      >
        {inputs}
      </StaffForm>
      <Feedback error={action.error} message={action.message} />
    </div>
  );
}

function settingValue(value: Cell) {
  try {
    return String(JSON.parse(String(value)));
  } catch {
    return String(value ?? "");
  }
}
function editable(resource: Resource, row: RecordRow) {
  if (resource === "enrollments") return row.status === "active";
  if (resource === "orders") return row.status === "pending";
  if (resource === "assessments")
    return ["submitted", "pending", "pending_review", "reviewed"].includes(
      String(row.status),
    );
  if (resource === "certificates") return !row.revoked_at;
  return ["announcements", "settings", "video-assets"].includes(resource);
}

function Records({ resource }: { resource: Resource }) {
  const [page, setPage] = useState(1);
  const [selected, setSelected] = useState<number>();
  const list = useStaffRead<Page<RecordRow>>(
    `/admin/records/${resource}?page=${page}`,
  );
  const columns = fields[resource];
  const current = list.data?.data.find((row) => row.id === selected);
  const create = [
    "enrollments",
    "announcements",
    "certificates",
    "video-assets",
    "settings",
    "categories",
    "skills",
  ].includes(resource);
  return (
    <div className="content-stack">
      <Card className="content-stack">
        <h2>{labels[resource]}</h2>
        {resource === "payments" && (
          <p>
            Review recorded captures. Payment-provider calls and refunds are
            handled outside this portal.
          </p>
        )}
        <Feedback error={list.error} />
        {list.loading && <p role="status">Loading records…</p>}
        {list.data && (
          <>
            {list.data.data.length ? (
              <DataTable
                caption={labels[resource]}
                columns={[
                  ...columns.map((field) => field.replaceAll("_", " ")),
                  "Action",
                ]}
                rows={list.data.data.map((row) => ({
                  id: String(row.id),
                  cells: [
                    ...columns.map((field) =>
                      field === "value"
                        ? settingValue(row[field])
                        : String(row[field] ?? "—"),
                    ),
                    resource === "video-assets" ? (
                      <a
                        className="text-link"
                        href={staffDownload(`/admin/videos/${row.id}`)}
                      >
                        Download video
                      </a>
                    ) : editable(resource, row) ? (
                      <Button
                        variant="quiet"
                        aria-label={`Manage record ${row.id}`}
                        onClick={() => setSelected(row.id)}
                      >
                        Manage
                      </Button>
                    ) : (
                      "—"
                    ),
                  ],
                }))}
              />
            ) : (
              <p>No records yet.</p>
            )}
            <Pager
              page={list.data}
              change={(value) => {
                setPage(value);
                setSelected(undefined);
              }}
            />
          </>
        )}
      </Card>
      {current && (
        <Card className="content-stack">
          <div className="staff-actions">
            <h2>Manage record #{current.id}</h2>
            <Button variant="quiet" onClick={() => setSelected(undefined)}>
              Close
            </Button>
          </div>
          <Mutation
            key={current.id}
            resource={resource}
            row={current}
            onSaved={list.reload}
          />
        </Card>
      )}
      {create && (
        <Card className="content-stack">
          <h2>
            {resource === "settings"
              ? "Update a setting"
              : resource === "certificates"
                ? "Issue certificate"
                : resource === "video-assets"
                  ? "Upload video"
                  : `Add ${labels[resource].toLowerCase()} record`}
          </h2>
          <Mutation resource={resource} onSaved={list.reload} />
        </Card>
      )}
    </div>
  );
}

export function AdminOperations() {
  const [resource, setResource] = useState<Resource>("enrollments");
  return (
    <div className="content-stack">
      <h1 className="page-title">Operations</h1>
      <nav className="staff-steps" aria-label="Operations modules">
        {resources.map((item) => (
          <Button
            key={item}
            variant="quiet"
            aria-current={item === resource ? "step" : undefined}
            onClick={() => setResource(item)}
          >
            {labels[item]}
          </Button>
        ))}
      </nav>
      <Records key={resource} resource={resource} />
    </div>
  );
}
