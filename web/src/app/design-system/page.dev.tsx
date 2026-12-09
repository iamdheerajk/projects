"use client";

import { useId, useState } from "react";
import { Info } from "lucide-react";
import { PublicLayout } from "@/components/layouts/academy-shell";
import {
  Button,
  Dropdown,
  Field,
  FileUpload,
  SearchBar,
} from "@/components/ui/controls";
import {
  BarChart,
  Card,
  DataTable,
  NotificationItem,
  ProgressBar,
  Skeleton,
  State,
} from "@/components/ui/data";
import { Breadcrumbs, Pagination, Tabs } from "@/components/ui/navigation";
import { Tooltip } from "@/components/ui/tooltip";
import { Dialog, Drawer } from "@/components/ui/overlay";

const samples = [
  { id: "web", cells: ["Web foundations", "In review"] },
  { id: "js", cells: ["JavaScript fundamentals", "Draft"] },
  { id: "tools", cells: ["Developer workflow", "Published"] },
];

export default function Showcase() {
  const [page, setPage] = useState(1);
  const [query, setQuery] = useState("");
  const [searchStatus, setSearchStatus] = useState("No saved searches.");
  const tipId = useId();
  const matches = samples.filter((item) =>
    item.cells[0].toLowerCase().includes(query.toLowerCase()),
  );

  return (
    <PublicLayout>
      <div className="site-wrap">
        <div className="section-heading">
          <Breadcrumbs
            items={[{ label: "Home", href: "/" }, { label: "Design system" }]}
          />
          <h1 className="page-title">Design system</h1>
          <p>Interactive component examples for development.</p>
        </div>
        <div className="showcase-grid">
          <Card className="content-stack">
            <h2>Brand colors</h2>
            <ul className="theme-samples">
              {[
                ["Midnight Navy", "navy"],
                ["Growth Green", "growth"],
                ["Skill Purple", "skill"],
                ["Soft White", "soft"],
                ["Achievement Amber", "achievement"],
                ["Neutral Gray", "gray"],
              ].map(([label, token]) => (
                <li key={token}>
                  <i style={{ background: `var(--${token})` }} />
                  {label}
                </li>
              ))}
            </ul>
          </Card>
          <Card className="content-stack">
            <h2>Actions</h2>
            <div className="flex flex-wrap gap-3">
              <Button
                onClick={() =>
                  setSearchStatus(
                    `Saved search: ${query || "All learning paths"}.`,
                  )
                }
              >
                Save search
              </Button>
              <Button
                variant="secondary"
                onClick={() => {
                  setQuery("");
                  setSearchStatus("Search cleared.");
                }}
              >
                Reset search
              </Button>
              <Button disabled>Unavailable</Button>
              <Tooltip id={tipId} label="Search the sample course table.">
                <Button
                  variant="quiet"
                  aria-describedby={tipId}
                  aria-label="Search help"
                >
                  <Info size={18} aria-hidden />
                </Button>
              </Tooltip>
            </div>
            <p role="status" className="ui-hint">
              {searchStatus}
            </p>
          </Card>
          <Card className="content-stack">
            <h2>Fields</h2>
            <Field
              label="Course title"
              id="course-title"
              placeholder="e.g. Web foundations"
              hint="Use a short, descriptive title."
            />
            <Field
              label="Contact email"
              id="contact-email"
              type="email"
              defaultValue="example"
              error="Enter a complete email address."
            />
            <Dropdown label="Visibility" id="visibility" defaultValue="private">
              <option value="private">Private draft</option>
              <option value="public">Public</option>
            </Dropdown>
            <FileUpload
              id="attachment"
              label="Lesson attachment"
              accept=".pdf"
              hint="PDF only. Selection stays on this device."
            />
          </Card>
          <Card className="content-stack">
            <h2>Overlays and navigation</h2>
            <div className="flex flex-wrap gap-3">
              <Dialog title="Submission details" trigger="Open dialog">
                <p>This is a sample submission with no saved changes.</p>
              </Dialog>
              <Drawer title="Course filters" trigger="Open drawer">
                <Dropdown id="drawer-status" label="Status">
                  <option>All statuses</option>
                  <option>Published</option>
                  <option>Draft</option>
                </Dropdown>
              </Drawer>
            </div>
            <Tabs
              label="Course details"
              items={[
                {
                  label: "Overview",
                  content: "A short summary of the course.",
                },
                {
                  label: "Materials",
                  content: "Exercises and supporting documents.",
                },
                { label: "Notes", content: "Private notes for the author." },
              ]}
            />
            <Pagination page={page} count={3} onChange={setPage} />
          </Card>
          <Card className="content-stack">
            <h2>Course table</h2>
            <SearchBar
              label="Search sample courses"
              placeholder="Search sample courses"
              value={query}
              onChange={(event) => setQuery(event.target.value)}
            />
            {matches.length ? (
              <DataTable
                caption="Matching courses"
                columns={["Course", "Status"]}
                rows={matches}
              />
            ) : (
              <State
                title="No matching courses"
                action={
                  <Button variant="secondary" onClick={() => setQuery("")}>
                    Clear search
                  </Button>
                }
              >
                Try a different course name.
              </State>
            )}
          </Card>
          <Card className="content-stack">
            <h2>Progress and activity</h2>
            <ProgressBar label="Learning path progress" value={66} />
            <BarChart
              title="Study activity"
              unit="minutes"
              values={[
                { label: "Mon", value: 20 },
                { label: "Tue", value: 35 },
                { label: "Wed", value: 12 },
                { label: "Thu", value: 30 },
              ]}
            />
            <NotificationItem
              title="New feedback"
              detail="A reviewer left notes on the lesson outline."
              dateTime="2026-12-08"
              timeLabel="Dec 8"
              unread
            />
          </Card>
          <Card className="content-stack">
            <h2>Feedback states</h2>
            <State title="No attachments">
              Selected files will appear here.
            </State>
            <State title="Couldn’t load courses" error>
              Check the connection and refresh to try again.
            </State>
          </Card>
          <Card className="content-stack">
            <h2>Loading</h2>
            <Skeleton label="Loading course details" />
          </Card>
        </div>
      </div>
    </PublicLayout>
  );
}
