import type { ReactNode } from "react";
import { WorkspaceLayout } from "@/components/layouts/academy-shell";

export default function Layout({ children }: { children: ReactNode }) {
  return <WorkspaceLayout area="instructor">{children}</WorkspaceLayout>;
}
