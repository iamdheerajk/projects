import { notFound } from "next/navigation";
import { ArticlePage } from "@/features/marketing/components/article-page";
import { information } from "@/features/marketing/services/content";
import { publicMetadata } from "@/features/marketing/services/seo";

type Props = { params: Promise<{ section: string }> };
export const dynamicParams = false;

export function generateStaticParams() {
  return Object.keys(information).map((section) => ({ section }));
}

export async function generateMetadata({ params }: Props) {
  const { section } = await params;
  const page = information[section];
  if (!page) notFound();
  return publicMetadata(
    `${page.title} | F5 Academy`,
    page.description,
    `/${section}/`,
  );
}

export default async function InformationPage({ params }: Props) {
  const page = information[(await params).section];
  if (!page) notFound();
  return <ArticlePage page={page} />;
}
