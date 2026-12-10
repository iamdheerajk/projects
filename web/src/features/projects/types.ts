export const endpoint = "/project-hub";
export const categories = {
  practice: "Practice",
  portfolio: "Portfolio",
  internal: "Internal F5",
  client: "Client",
  team: "Team",
  paid: "Paid project",
};
export type Category = keyof typeof categories;
export type Skill = { id: number; name: string };
export type Match = Skill & {
  required: boolean;
  level: "verified" | "assessed" | "missing";
};
export type Project = {
  id: number;
  title: string;
  description: string;
  category: Category;
  currency: string | null;
  status: string;
  applications_close_at: string;
  due_at: string;
  amount_minor: number | string;
  eligible?: boolean;
  assessed?: number;
  verified?: number;
};
export type Milestone = {
  id: number;
  title: string;
  criteria: string;
  due_at: string;
  amount_minor: number;
};
export type Detail = Project & {
  requirements: string;
  terms: string;
  repository_url: string | null;
  manage: boolean;
  application: { id: number; status: string } | null;
  applications_open: boolean;
  can_apply: boolean;
  matches: Match[];
  has_workspace: boolean;
  milestones: Milestone[];
};
export type Task = {
  id: number;
  title: string;
  description: string | null;
  repository_url: string | null;
  project_team_id: number;
  assignee_id: number | null;
  project_milestone_id: number | null;
  status: string;
  due_at: string | null;
};
export type Member = {
  id: number;
  user_id: number;
  name: string;
  project_team_id: number;
  role: string;
};
export type Team = { id: number; name: string };
export type Deliverable = {
  id: number;
  project_task_id: number;
  status: string;
  body: string | null;
  submission_url: string | null;
  submitter_id: number;
  created_at: string;
  portfolio_item_id: number | null;
  attachments: { id: number; name: string }[];
  review: { feedback: string; score: string | null } | null;
};
export type Workspace = {
  manage: boolean;
  viewer_id: number;
  tasks: Task[];
  teams: Team[];
  members: Member[];
  deliverables: Deliverable[];
  applications: {
    id: number;
    name: string;
    status: string;
    cover_note: string;
    portfolio_url: string | null;
    skill_match: Match[];
    terms_accepted_at: string | null;
  }[];
  comments: {
    id: number;
    project_task_id: number;
    name: string;
    body: string;
    created_at: string;
  }[];
  payments: {
    id: number;
    payee_id: number;
    project_milestone_id: number;
    status: string;
    amount: number | string;
    currency: string;
    reference: string;
    created_at: string;
  }[];
  disputes: {
    id: number;
    opened_by_id: number;
    reason: string;
    status: string;
    resolution: string | null;
  }[];
};

export function label(status: string) {
  return (
    {
      todo: "To do",
      in_progress: "In progress",
      review: "In review",
      revision: "Revision requested",
      approved: "Approved",
      submitted: "Submitted",
      rejected: "Declined",
      selected: "Selected",
    }[status] ?? status.replaceAll("_", " ")
  );
}

export function money(currency: string, amountMinor: number) {
  return new Intl.NumberFormat(undefined, {
    style: "currency",
    currency,
  }).format(amountMinor / 100);
}
