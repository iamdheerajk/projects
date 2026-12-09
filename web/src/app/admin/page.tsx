import { Card, State } from "@/components/ui/data";
import { Breadcrumbs } from "@/components/ui/navigation";
import { ApiStatus } from "@/features/platform/components/api-status";

export default function AdminPage() {
  return (
    <>
      <Breadcrumbs
        items={[{ label: "Home", href: "/" }, { label: "Admin portal" }]}
      />
      <div id="overview">
        <h1 className="page-title">Platform overview</h1>
        <p className="intro-copy">
          Check the connection to the versioned Academy API.
        </p>
      </div>
      <div className="workspace-grid">
        <Card id="status" className="content-stack portal-accent">
          <h2>Platform status</h2>
          <ApiStatus />
        </Card>
        <Card className="content-stack">
          <h2>Activity</h2>
          <State title="No sample alerts">
            System alerts will appear here when available.
          </State>
        </Card>
      </div>
    </>
  );
}
