"use client";

import { MoonStar } from "lucide-react";
import { useEffect } from "react";
import { Button } from "@/components/ui/controls";

export function ThemeToggle() {
  useEffect(() => {
    try {
      const saved = localStorage.getItem("f5-theme");
      if (saved === "light" || saved === "dark")
        document.documentElement.dataset.theme = saved;
    } catch {
      // The system preference remains the default when storage is unavailable.
    }
  }, []);

  function toggle() {
    const root = document.documentElement;
    const dark =
      root.dataset.theme === "dark" ||
      (!root.dataset.theme &&
        matchMedia("(prefers-color-scheme: dark)").matches);
    const theme = dark ? "light" : "dark";
    root.dataset.theme = theme;
    try {
      localStorage.setItem("f5-theme", theme);
    } catch {
      // The current page can still use the selected theme.
    }
  }

  return (
    <Button variant="quiet" onClick={toggle} aria-label="Toggle color theme">
      <MoonStar size={18} aria-hidden />
    </Button>
  );
}
