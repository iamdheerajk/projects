import { Suspense } from "react";
import { WorkspaceLayout } from "@/components/layouts/academy-shell";
import { ProjectHub } from "@/features/projects/marketplace";

export default function Page() {
  return (
    <WorkspaceLayout area="projects">
      <Suspense fallback={<p role="status">Loading Project Hub…</p>}>
        <ProjectHub manager />
      </Suspense>
    </WorkspaceLayout>
  );
}
