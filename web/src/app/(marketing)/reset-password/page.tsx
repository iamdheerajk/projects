import { PageIntro } from "@/features/marketing/components/content";
import { RecoveryForm } from "@/features/account/recovery";
import { publicMetadata } from "@/features/marketing/services/seo";

export const metadata = publicMetadata(
  "Choose a new password | F5 Academy",
  "Use at least 12 characters for your new password.",
  "/reset-password/",
  true,
);

export default function Page() {
  return (
    <div className="site-wrap marketing-page">
      <PageIntro
        title="Choose a new password"
        description="Use at least 12 characters for your new password."
      />
      <div className="form-card account-card">
        <RecoveryForm mode="reset-password" />
      </div>
    </div>
  );
}
