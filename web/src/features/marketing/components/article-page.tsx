import Image from "next/image";
import Link from "next/link";
import { ArrowRight } from "lucide-react";
import { buttonClass } from "@/components/ui/controls";
import { PageIntro } from "./content";
import type { f5Coders } from "../services/content";

export function ArticlePage({
  page,
  parent,
}: {
  page: typeof f5Coders;
  parent?: { label: string; href: string };
}) {
  return (
    <article className="site-wrap marketing-page">
      <PageIntro
        title={page.title}
        description={page.description}
        parent={parent}
      />
      <div
        className={`article-layout${page.image ? " article-layout--image" : ""}`}
      >
        <div className="article-sections">
          {page.sections.map((section) => (
            <section key={section.heading}>
              <h2>{section.heading}</h2>
              <p>{section.body}</p>
              {section.points && (
                <ul className="article-list">
                  {section.points.map((point) => (
                    <li key={point}>{point}</li>
                  ))}
                </ul>
              )}
            </section>
          ))}
          {page.action && (
            <div>
              <Link className={buttonClass()} href={page.action.href}>
                {page.action.label}
                <ArrowRight size={17} aria-hidden />
              </Link>
            </div>
          )}
        </div>
        {page.image && (
          <Image
            className="marketing-photo"
            src={page.image}
            alt=""
            width={960}
            height={640}
            unoptimized
          />
        )}
      </div>
    </article>
  );
}
