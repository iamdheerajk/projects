import Link from "next/link";
import { FAQList, PageIntro } from "@/features/marketing/components/content";
import { faq } from "@/features/marketing/services/content";
import { publicMetadata } from "@/features/marketing/services/seo";

const description =
  "Find answers about courses, projects, career opportunities, and getting started with F5 Academy.";
export const metadata = publicMetadata(
  "FAQ | F5 Academy",
  description,
  "/faq/",
);

export default function FAQPage() {
  return (
    <div className="site-wrap marketing-page">
      <PageIntro title="Frequently asked questions" description={description} />
      <div className="article-layout">
        <FAQList items={faq} />
        <p className="faq-extra">
          Still have a question?{" "}
          <Link href="/contact/" className="text-link">
            Contact us
          </Link>
          .
        </p>
      </div>
    </div>
  );
}
