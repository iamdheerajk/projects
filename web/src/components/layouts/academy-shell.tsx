import Image from "next/image";
import { WorkspaceAccess } from "@/features/account/workspace-access";
import Link from "next/link";
import type { ReactNode } from "react";
import {
  Award,
  Workflow,
  ChartNoAxesColumnIncreasing,
  Bell,
  BriefcaseBusiness,
  CircleHelp,
  Receipt,
  ClipboardCheck,
  Compass,
  FolderKanban,
  Settings,
  Timer,
  UserRound,
  BookOpen,
  Braces,
  GraduationCap,
  LayoutDashboard,
  Menu,
  PanelsTopLeft,
  ShieldCheck,
} from "lucide-react";
import { Drawer } from "@/components/ui/overlay";
import { buttonClass } from "@/components/ui/controls";
import { ThemeToggle } from "./theme-toggle";

export function Brand() {
  return (
    <Link className="brand" href="/">
      <span className="brand-mark">
        <Image
          src="/academy-mark.webp"
          width={144}
          height={144}
          alt=""
          unoptimized
        />
      </span>
      <span>
        F5 <strong>Academy</strong>
      </span>
    </Link>
  );
}

export function PublicLayout({ children }: { children: ReactNode }) {
  const links = (
    <>
      <Link href="/courses/">Courses</Link>
      <Link href="/learning-paths/">Learning paths</Link>
      <Link href="/projects/">Projects</Link>
      <Link href="/career-development/">Careers</Link>
    </>
  );
  return (
    <>
      <header className="site-header">
        <div className="site-wrap site-header-inner">
          <Brand />
          <nav className="public-nav" aria-label="Main navigation">
            {links}
          </nav>
          <div className="header-actions">
            <ThemeToggle />
            <Link
              className={`${buttonClass("quiet")} public-workspace`}
              href="/login/"
            >
              Log in
            </Link>
            <Link
              className={`${buttonClass()} public-workspace`}
              href="/register/"
            >
              Get started
            </Link>
            <div className="mobile-nav">
              <Drawer
                trigger={
                  <>
                    <Menu size={18} aria-hidden />
                    <span className="sr-only">Menu</span>
                  </>
                }
                title="Menu"
              >
                <nav className="drawer-links" aria-label="Main navigation">
                  {links}
                  <Link href="/login/">Log in</Link>
                  <Link href="/register/">Get started</Link>
                </nav>
              </Drawer>
            </div>
          </div>
        </div>
      </header>
      <main id="content" tabIndex={-1}>
        {children}
      </main>
      <footer className="marketing-footer">
        <div className="site-wrap">
          <div className="marketing-footer-grid">
            <div>
              <Brand />
              <p>Learn by building. Show what you can do.</p>
            </div>
            <nav aria-label="Explore">
              <h2>Explore</h2>
              <Link href="/courses/">Course catalogue</Link>
              <Link href="/learning-paths/">Learning paths</Link>
              <Link href="/projects/">Project opportunities</Link>
              <Link href="/career-development/">Career development</Link>
              <Link href="/workshops-internships/">
                Workshops &amp; internships
              </Link>
            </nav>
            <nav aria-label="About">
              <h2>Academy</h2>
              <Link href="/about/">About F5 Academy</Link>
              <Link href="/about/f5-coders/">About F5 Coders</Link>
              <Link href="/contact/">Contact</Link>
              <Link href="/faq/">FAQ</Link>
            </nav>
            <nav aria-label="Account">
              <h2>Account</h2>
              <Link href="/login/">Log in</Link>
              <Link href="/register/">Register</Link>
              <Link href="/student/">Student dashboard</Link>
              {process.env.NODE_ENV === "development" && (
                <Link href="/design-system/">Design system</Link>
              )}
            </nav>
          </div>
          <div className="marketing-footer-bottom">
            <span>© {new Date().getFullYear()} F5 Academy</span>
            <nav aria-label="Policies">
              <Link href="/privacy/">Privacy</Link>
              <Link href="/terms/">Terms</Link>
              <Link href="/refund-policy/">Refund policy</Link>
            </nav>
          </div>
        </div>
      </footer>
    </>
  );
}

type Workspace = "student" | "instructor" | "admin" | "mentor" | "projects";

const spaces = {
  student: {
    label: "Student dashboard",
    icon: GraduationCap,
    links: [
      { href: "/student/", label: "Dashboard", icon: LayoutDashboard },
      { href: "/student/library/", label: "My Learning", icon: BookOpen },
      {
        href: "/student/progress/",
        label: "Learning progress",
        icon: ChartNoAxesColumnIncreasing,
      },
      { href: "/student/orders/", label: "Purchase history", icon: Receipt },
      { href: "/student/explore/", label: "Explore Courses", icon: Compass },
      { href: "/student/focus/", label: "Focus Zone", icon: Timer },
      {
        href: "/student/assignments/",
        label: "Assignments",
        icon: ClipboardCheck,
      },
      { href: "/student/projects/", label: "Projects", icon: FolderKanban },
      {
        href: "/student/career/",
        label: "Career Studio",
        icon: BriefcaseBusiness,
      },
      {
        href: "/student/community/",
        label: "Community and support",
        icon: CircleHelp,
      },
      { href: "/student/skills/", label: "My Skills", icon: Braces },
      {
        href: "/student/portfolio/",
        label: "Portfolio",
        icon: BriefcaseBusiness,
      },
      { href: "/student/certificates/", label: "Certificates", icon: Award },
      { href: "/student/notifications/", label: "Notifications", icon: Bell },
      { href: "/account/#profile", label: "Profile", icon: UserRound },
      { href: "/account/#security", label: "Settings", icon: Settings },
      {
        href: "/communication-preferences/",
        label: "Communication preferences",
        icon: Bell,
      },
      { href: "/contact/", label: "Support", icon: CircleHelp },
    ],
  },
  projects: {
    label: "Project manager",
    icon: FolderKanban,
    links: [
      {
        href: "/project-manager/",
        label: "Manage projects",
        icon: FolderKanban,
      },
      {
        href: "/project-manager/?new=1",
        label: "Create project",
        icon: ClipboardCheck,
      },
      { href: "/account/", label: "Account", icon: Settings },
    ],
  },
  instructor: {
    label: "Instructor portal",
    icon: PanelsTopLeft,
    links: [
      { href: "#overview", label: "Overview", icon: LayoutDashboard },
      { href: "/instructor/courses/", label: "Course builder", icon: BookOpen },
      {
        href: "/instructor/reviews/",
        label: "Assessment reviews",
        icon: ClipboardCheck,
      },
    ],
  },
  mentor: {
    label: "Mentor portal",
    icon: CircleHelp,
    links: [{ href: "/mentor/", label: "Lesson support", icon: CircleHelp }],
  },
  admin: {
    label: "Admin portal",
    icon: ShieldCheck,
    links: [
      { href: "/admin/", label: "Overview", icon: LayoutDashboard },
      { href: "/admin/community/", label: "Community", icon: CircleHelp },
      {
        href: "/admin/business/",
        label: "Business intelligence",
        icon: ChartNoAxesColumnIncreasing,
      },
      { href: "/admin/users/", label: "People", icon: GraduationCap },
      { href: "/admin/courses/", label: "Course builder", icon: BookOpen },
      {
        href: "/admin/reviews/",
        label: "Assessment reviews",
        icon: ClipboardCheck,
      },
      { href: "/project-manager/", label: "Project Hub", icon: FolderKanban },
      { href: "/admin/project-skills/", label: "Project skills", icon: Braces },
      { href: "/admin/operations/", label: "Operations", icon: ShieldCheck },
      { href: "/admin/commerce/", label: "Commerce", icon: Receipt },
      {
        href: "/admin/career/",
        label: "Career content",
        icon: BriefcaseBusiness,
      },
      { href: "/admin/automation/", label: "Automation", icon: Workflow },
      { href: "/admin/mentor/", label: "Lesson support", icon: CircleHelp },
    ],
  },
};

export function WorkspaceLayout({
  area,
  children,
}: {
  area: Workspace;
  children: ReactNode;
}) {
  const workspace = spaces[area];
  const links = (
    <nav className="workspace-links" aria-label={workspace.label}>
      {workspace.links.map(({ href, label, icon: Icon }) => (
        <Link href={href} key={href}>
          <Icon size={18} aria-hidden /> {label}
        </Link>
      ))}
    </nav>
  );
  return (
    <div className="workspace">
      <aside className="workspace-sidebar">
        <Brand />
        {links}
      </aside>
      <div className="workspace-main">
        <header className="workspace-header">
          <div className="workspace-label">
            <workspace.icon size={20} aria-hidden /> {workspace.label}
          </div>
          <div className="header-actions">
            <ThemeToggle />
            <div className="mobile-nav">
              <Drawer
                trigger={
                  <>
                    <Menu size={18} aria-hidden />
                    <span className="sr-only">Menu</span>
                  </>
                }
                title={workspace.label}
              >
                <Brand />
                {links}
              </Drawer>
            </div>
          </div>
        </header>
        <main id="content" className="workspace-content" tabIndex={-1}>
          <WorkspaceAccess portal={area}>{children}</WorkspaceAccess>
        </main>
      </div>
    </div>
  );
}

export function FocusLayout({ children }: { children: ReactNode }) {
  return (
    <>
      <header className="site-header">
        <div className="site-wrap site-header-inner">
          <Brand />
          <div className="header-actions">
            <ThemeToggle />
            <Link href="/student/" className={buttonClass("secondary")}>
              Exit lesson
            </Link>
          </div>
        </div>
      </header>
      <main id="content" className="focus-content" tabIndex={-1}>
        {children}
      </main>
    </>
  );
}
