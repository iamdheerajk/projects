import { Suspense } from "react";
import { CareerLibrary } from "@/features/career/library";

export default function Page() {
  return (
    <Suspense fallback={<p role="status">Loading Career Studio…</p>}>
      <CareerLibrary />
    </Suspense>
  );
}
