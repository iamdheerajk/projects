import { Suspense } from "react";
import { PublicIdentity } from "@/features/identity/public";
export const metadata = { robots: { index: false, follow: false } };
export default function Page() {
  return (
    <Suspense fallback={<p>Loading…</p>}>
      <PublicIdentity kind="portfolio" />
    </Suspense>
  );
}
