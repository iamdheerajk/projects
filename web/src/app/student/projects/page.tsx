import { Suspense } from "react";
import { ProjectHub } from "@/features/projects/marketplace";

export default function Page() {
  return (
    <Suspense fallback={<p role="status">Loading Project Hub…</p>}>
      <ProjectHub />
    </Suspense>
  );
}
