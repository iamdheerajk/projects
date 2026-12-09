import { PageIntro } from "@/features/marketing/components/content";
import { RecoveryForm } from "@/features/account/recovery";
import { publicMetadata } from "@/features/marketing/services/seo";

export const metadata = publicMetadata(
  "Verify your email | F5 Academy",
  "Open the verification link sent to your email address.",
  "/verify-email/",
  true,
);

export default function Page() {
  return (
    <div className="site-wrap marketing-page">
      <PageIntro
        title="Verify your email"
        description="Open the verification link sent to your email address."
      />
      <div className="form-card account-card">
        <RecoveryForm mode="verify-email" />
      </div>
    </div>
  );
}
