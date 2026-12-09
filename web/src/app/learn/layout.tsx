import type { ReactNode } from "react";
import { FocusLayout } from "@/components/layouts/academy-shell";

export default function Layout({ children }: { children: ReactNode }) {
  return <FocusLayout>{children}</FocusLayout>;
}
