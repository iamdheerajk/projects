import Link from "next/link";
import { PageIntro } from "@/features/marketing/components/content";
import { AccountSettings } from "@/features/account/account-settings";
import { publicMetadata } from "@/features/marketing/services/seo";

export const metadata = publicMetadata(
  "Account settings | F5 Academy",
  "Manage your profile, learning preferences, and account security.",
  "/account/",
  true,
);

export default function Page() {
  return (
    <div className="site-wrap marketing-page">
      <PageIntro
        title="Account settings"
        description="Manage your profile, learning preferences, and account security."
      />
      <AccountSettings />
      <Link href="/communication-preferences/" className="inline-cta">
        Communication preferences
      </Link>
    </div>
  );
}
