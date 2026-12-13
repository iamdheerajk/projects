import { Suspense } from "react";
import { CareerStudioAdmin } from "@/features/career/studio";

export default function Page() {
  return (
    <Suspense fallback={<p role="status">Loading career content studio…</p>}>
      <CareerStudioAdmin />
    </Suspense>
  );
}
