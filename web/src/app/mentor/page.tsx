import { CommunityStaff } from "@/features/community/staff";
import { WorkspaceLayout } from "@/components/layouts/academy-shell";
import { MentorInbox } from "@/features/learning/mentor-inbox";

export default function Page() {
  return (
    <WorkspaceLayout area="mentor">
      <CommunityStaff />
      <MentorInbox />
    </WorkspaceLayout>
  );
}
