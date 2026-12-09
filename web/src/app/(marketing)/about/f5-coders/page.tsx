import { ArticlePage } from "@/features/marketing/components/article-page";
import { f5Coders } from "@/features/marketing/services/content";
import { publicMetadata } from "@/features/marketing/services/seo";

export const metadata = publicMetadata(
  "About F5 Coders | F5 Academy",
  f5Coders.description,
  "/about/f5-coders/",
);

export default function F5CodersPage() {
  return (
    <ArticlePage
      page={f5Coders}
      parent={{ label: "About F5 Academy", href: "/about/" }}
    />
  );
}
