import { MessagesSquare } from "lucide-react";
import Link from "next/link";
import { PageIntro } from "@/features/marketing/components/content";
import { MarketingForm } from "@/features/marketing/components/forms";
import { publicMetadata } from "@/features/marketing/services/seo";

const description =
  "Get in touch about courses, workshops, project opportunities, and your account.";
export const metadata = publicMetadata(
  "Contact | F5 Academy",
  description,
  "/contact/",
);

export default function ContactPage() {
  return (
    <div className="site-wrap marketing-page">
      <PageIntro title="Contact F5 Academy" description={description} />
      <div className="contact-grid">
        <section className="form-card">
          <h2>Send an enquiry</h2>
          <MarketingForm kind="contact" />
        </section>
        <aside className="contact-aside">
          <MessagesSquare size={26} aria-hidden />
          <h2>Looking for a quick answer?</h2>
          <p>
            Our FAQ covers prerequisites, course availability, and how project
            opportunities work.
          </p>
          <Link href="/faq/" className="inline-cta">
            Read the FAQ
          </Link>
        </aside>
      </div>
    </div>
  );
}
