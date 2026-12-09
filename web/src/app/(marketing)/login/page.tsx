import Link from "next/link";
import { PageIntro } from "@/features/marketing/components/content";
import { AccountForm } from "@/features/marketing/components/forms";
import { publicMetadata } from "@/features/marketing/services/seo";

const description =
  "Sign in to your learner account to return to the student dashboard.";
export const metadata = publicMetadata(
  "Log in | F5 Academy",
  description,
  "/login/",
  true,
);

export default function AccountPage() {
  return (
    <div className="site-wrap marketing-page">
      <PageIntro title="Log in" description={description} />
      <div className="form-card account-card">
        <AccountForm mode="login" />
        <p>
          <Link href="/forgot-password/" className="text-link">
            Forgot your password?
          </Link>
        </p>
        <p>
          New to F5 Academy?{" "}
          <Link href="/register/" className="text-link">
            Create an account
          </Link>
        </p>
      </div>
    </div>
  );
}
