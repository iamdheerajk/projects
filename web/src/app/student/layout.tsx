import { StudentDataProvider } from "@/features/student/data";
import type { ReactNode } from "react";
import { WorkspaceLayout } from "@/components/layouts/academy-shell";

export default function Layout({ children }: { children: ReactNode }) {
  return (
    <WorkspaceLayout area="student">
      <StudentDataProvider>{children}</StudentDataProvider>
    </WorkspaceLayout>
  );
}
