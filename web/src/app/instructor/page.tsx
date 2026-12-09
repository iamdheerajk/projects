import { Card, DataTable, NotificationItem } from "@/components/ui/data";
import { Breadcrumbs } from "@/components/ui/navigation";

export default function InstructorPage() {
  return (
    <>
      <Breadcrumbs
        items={[{ label: "Home", href: "/" }, { label: "Instructor portal" }]}
      />
      <div id="overview">
        <h1 className="page-title">Instructor workspace</h1>
        <p className="intro-copy">A preview of course planning and review.</p>
      </div>
      <div className="workspace-grid">
        <Card id="courses" className="content-stack portal-accent">
          <h2>Sample courses</h2>
          <DataTable
            caption="Sample courses"
            columns={["Course", "Status"]}
            rows={[
              { id: "web", cells: ["Web foundations", "In review"] },
              { id: "js", cells: ["JavaScript fundamentals", "Draft"] },
            ]}
          />
        </Card>
        <Card className="content-stack">
          <h2>Review activity</h2>
          <NotificationItem
            title="Outline reviewed"
            detail="Sample feedback on Web foundations."
            dateTime="2026-12-08"
            timeLabel="Dec 8"
            unread
          />
        </Card>
      </div>
    </>
  );
}
