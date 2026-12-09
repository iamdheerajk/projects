"use client";

import Link from "next/link";
import { ChevronRight } from "lucide-react";
import {
  useId,
  useRef,
  useState,
  type KeyboardEvent,
  type ReactNode,
} from "react";
import { Button } from "./controls";

export function Breadcrumbs({
  items,
}: {
  items: { label: string; href?: string }[];
}) {
  return (
    <nav aria-label="Breadcrumb">
      <ol className="ui-breadcrumbs">
        {items.map((item, index) => (
          <li key={item.label}>
            {index > 0 && <ChevronRight size={15} aria-hidden />}
            {item.href && index !== items.length - 1 ? (
              <Link href={item.href}>{item.label}</Link>
            ) : (
              <span
                aria-current={index === items.length - 1 ? "page" : undefined}
              >
                {item.label}
              </span>
            )}
          </li>
        ))}
      </ol>
    </nav>
  );
}

export function Tabs({
  items,
  label,
  mountInactive = true,
}: {
  items: { label: string; content: ReactNode }[];
  label: string;
  mountInactive?: boolean;
}) {
  const [current, setCurrent] = useState(0);
  const buttons = useRef<(HTMLButtonElement | null)[]>([]);
  const id = useId();

  function navigate(event: KeyboardEvent, index: number) {
    const last = items.length - 1;
    const positions: Record<string, number> = {
      ArrowLeft: index === 0 ? last : index - 1,
      ArrowRight: index === last ? 0 : index + 1,
      Home: 0,
      End: last,
    };
    const next = positions[event.key];
    if (next === undefined) return;
    event.preventDefault();
    setCurrent(next);
    buttons.current[next]?.focus();
  }

  return (
    <div>
      <div role="tablist" aria-label={label} className="ui-tabs">
        {items.map((item, index) => (
          <button
            ref={(button) => {
              buttons.current[index] = button;
            }}
            type="button"
            key={item.label}
            id={`${id}-tab-${index}`}
            role="tab"
            aria-selected={index === current}
            aria-controls={`${id}-panel-${index}`}
            tabIndex={index === current ? 0 : -1}
            onClick={() => setCurrent(index)}
            onKeyDown={(event) => navigate(event, index)}
          >
            {item.label}
          </button>
        ))}
      </div>
      {items.map((item, index) => (
        <div
          key={item.label}
          className="ui-tab-panel"
          id={`${id}-panel-${index}`}
          role="tabpanel"
          aria-labelledby={`${id}-tab-${index}`}
          hidden={index !== current}
          tabIndex={0}
        >
          {mountInactive || index === current ? item.content : null}
        </div>
      ))}
    </div>
  );
}

export function Pagination({
  page,
  count,
  onChange,
}: {
  page: number;
  count: number;
  onChange: (page: number) => void;
}) {
  return (
    <nav aria-label="Pagination" className="ui-pagination">
      <Button
        variant="secondary"
        disabled={page <= 1}
        onClick={() => onChange(page - 1)}
      >
        Previous
      </Button>
      <span aria-live="polite">
        Page {page} of {count}
      </span>
      <Button
        variant="secondary"
        disabled={page >= count}
        onClick={() => onChange(page + 1)}
      >
        Next
      </Button>
    </nav>
  );
}
