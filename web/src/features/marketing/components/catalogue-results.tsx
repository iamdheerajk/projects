"use client";

import { useSearchParams } from "next/navigation";
import type { Course } from "../services/catalogue";
import { CatalogueFilter } from "./catalogue-filter";

export function CatalogueResults({ courses }: { courses: Course[] }) {
  const category = useSearchParams().get("category") ?? "";
  return (
    <CatalogueFilter
      key={category}
      courses={courses}
      initialCategory={category}
    />
  );
}
