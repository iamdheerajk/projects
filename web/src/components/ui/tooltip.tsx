"use client";

import { useEffect, useState, type ReactNode } from "react";

export function Tooltip({
  id,
  label,
  children,
}: {
  id: string;
  label: string;
  children: ReactNode;
}) {
  const [dismissed, setDismissed] = useState(false);
  const [hovered, setHovered] = useState(false);
  const [focused, setFocused] = useState(false);

  useEffect(() => {
    if (!hovered && !focused) return;

    function dismiss(event: KeyboardEvent) {
      if (event.key === "Escape") setDismissed(true);
    }

    document.addEventListener("keydown", dismiss);
    return () => document.removeEventListener("keydown", dismiss);
  }, [hovered, focused]);

  return (
    <span
      className="ui-tooltip-wrap"
      data-dismissed={dismissed || undefined}
      onPointerEnter={() => {
        setHovered(true);
        setDismissed(false);
      }}
      onPointerLeave={() => setHovered(false)}
      onFocus={() => {
        setFocused(true);
        setDismissed(false);
      }}
      onBlur={() => setFocused(false)}
    >
      {children}
      <span id={id} className="ui-tooltip" role="tooltip">
        {label}
      </span>
    </span>
  );
}
