import { PageIntro } from "@/features/marketing/components/content";
import { RecoveryForm } from "@/features/account/recovery";
import { publicMetadata } from "@/features/marketing/services/seo";

export const metadata = publicMetadata(
  "Forgot your password? | F5 Academy",
  "Request a password reset link.",
  "/forgot-password/",
  true,
);

export default function Page() {
  return (
    <div className="site-wrap marketing-page">
      <PageIntro
        title="Forgot your password?"
        description="Request a password reset link."
      />
      <div className="form-card account-card">
        <RecoveryForm mode="forgot-password" />
      </div>
    </div>
  );
}
