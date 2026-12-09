import Link from "next/link";
import { PageIntro } from "@/features/marketing/components/content";
import { AccountForm } from "@/features/marketing/components/forms";
import { publicMetadata } from "@/features/marketing/services/seo";

const description =
  "Start exploring the learner workspace with a free F5 Academy account.";
export const metadata = publicMetadata(
  "Create your account | F5 Academy",
  description,
  "/register/",
  true,
);

export default function AccountPage() {
  return (
    <div className="site-wrap marketing-page">
      <PageIntro title="Create your account" description={description} />
      <div className="form-card account-card">
        <AccountForm mode="register" />
        <p>
          Already have an account?{" "}
          <Link href="/login/" className="text-link">
            Log in
          </Link>
        </p>
      </div>
    </div>
  );
}
