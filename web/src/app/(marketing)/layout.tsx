import { Suspense, type ReactNode } from "react";
import { PublicLayout } from "@/components/layouts/academy-shell";
import { CampaignTracker } from "@/features/marketing/components/tracking";

export default function Layout({ children }: { children: ReactNode }) {
  return (
    <PublicLayout>
      <Suspense fallback={null}>
        <CampaignTracker />
      </Suspense>
      {children}
    </PublicLayout>
  );
}
