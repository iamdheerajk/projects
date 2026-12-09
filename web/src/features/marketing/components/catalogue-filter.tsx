"use client";

import { useState } from "react";
import { Button, SearchBar } from "@/components/ui/controls";
import { State } from "@/components/ui/data";
import type { Course } from "../services/catalogue";
import { CourseCards } from "./content";

export function CatalogueFilter({
  courses,
  initialCategory,
}: {
  courses: Course[];
  initialCategory: string;
}) {
  const categories = Array.from(
    new Set(courses.map((course) => course.category)),
  );
  const [category, setCategory] = useState(
    categories.includes(initialCategory) ? initialCategory : "",
  );
  const [query, setQuery] = useState("");
  const normalized = query.trim().toLowerCase();
  const matches = courses.filter(
    (course) =>
      (!category || course.category === category) &&
      `${course.title} ${course.category} ${course.summary}`
        .toLowerCase()
        .includes(normalized),
  );

  if (!courses.length)
    return (
      <State title="No courses are published at the moment">
        Check back for new course outlines.
      </State>
    );

  return (
    <>
      <div className="catalogue-controls">
        <SearchBar
          label="Search courses"
          placeholder="Search courses"
          value={query}
          onChange={(event) => setQuery(event.target.value)}
        />
        <div
          className="catalogue-filters"
          role="group"
          aria-label="Filter by category"
        >
          {["", ...categories].map((name) => (
            <button
              className="filter-pill"
              type="button"
              key={name}
              aria-pressed={category === name}
              onClick={() => setCategory(name)}
            >
              {name || "All courses"}
            </button>
          ))}
        </div>
      </div>
      <p className="catalogue-count" aria-live="polite">
        {matches.length} {matches.length === 1 ? "course" : "courses"}
      </p>
      {matches.length ? (
        <CourseCards courses={matches} />
      ) : (
        <State
          title="No matching courses"
          action={
            <Button
              variant="secondary"
              onClick={() => {
                setQuery("");
                setCategory("");
              }}
            >
              Clear filters
            </Button>
          }
        >
          Try a different search term or category.
        </State>
      )}
    </>
  );
}
