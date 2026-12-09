"use client";

import Link from "next/link";
import { usePathname, useSearchParams } from "next/navigation";
import { useEffect, useRef, type ReactNode } from "react";
import { ArrowRight } from "lucide-react";
import { buttonClass, type ButtonVariant } from "@/components/ui/controls";
import { captureAttribution, emitConversion } from "../services/attribution";

export function CampaignTracker() {
  const pathname = usePathname();
  const search = useSearchParams();
  useEffect(() => {
    captureAttribution({ pathname, search: search.toString() });
  }, [pathname, search]);
  return null;
}

export function CourseView({ slug }: { slug: string }) {
  const tracked = useRef("");
  useEffect(() => {
    if (tracked.current !== slug) {
      tracked.current = slug;
      emitConversion("course_view", { course_slug: slug });
    }
  }, [slug]);
  return null;
}

export function ExploreCourses({
  children = "Explore courses",
  placement,
  variant,
  className = "",
}: {
  children?: ReactNode;
  placement: string;
  variant?: ButtonVariant;
  className?: string;
}) {
  return (
    <Link
      href="/courses/"
      className={`${buttonClass(variant)} ${className}`}
      onClick={() => emitConversion("explore_courses", { placement })}
    >
      {children}
      <ArrowRight size={17} aria-hidden />
    </Link>
  );
}
