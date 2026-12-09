# F5 Academy design system

F5 Academy uses a quiet, editorial public site and task-focused workspaces. Midnight Navy anchors the identity. Purple marks interactive elements and learning progress. Green conveys completion and Amber signals attention. Use the Academy emblem in compact navigation and keep the full F5 Coders artwork available for brand applications. The public hero pairs photography with one direct next action.

## Tokens

The source of truth is [tokens.css](web/src/app/tokens.css). Use semantic values for text, controls and status. The six brand colors are available for identity and illustration.

| Brand color | Token | Value |
| --- | --- | --- |
| Midnight Navy | `--navy` | `#111827` |
| Growth Green | `--growth` | `#16A34A` |
| Skill Purple | `--skill` | `#7C3AED` |
| Soft White | `--soft` | `#F8FAFC` |
| Achievement Amber | `--achievement` | `#F59E0B` |
| Neutral Gray | `--gray` | `#E5E7EB` |

| System | Tokens and use |
| --- | --- |
| Surfaces and contrast | Use `--canvas`, `--surface`, `--surface-alt`, `--ink` and `--muted`. Use `--primary` with `--on-primary`. Pair status colors with their matching `-soft` backgrounds and include a text label. |
| Typography | Self-hosted Inter Variable. Supporting text ranges from 12 to 18 px. Use `--text-title` for page headings and `--text-hero` for the public headline. |
| Spacing | Four-pixel base. The scale provides 4, 8, 12, 16, 20, 24, 32, 40 and 48 px steps. Use 16–24 px for component padding and 24–48 px between sections. |
| Borders and radius | `--line` for structural dividers, `--control-border` for interactive outlines, and `--border-width` for thickness. Radius ranges from 0.45 rem for controls to 1 rem for panels. |
| Shadow and elevation | `--shadow-low` for cards and `--shadow-high` for overlays. Tooltips have an elevation token. Native modal dialogs use the browser top layer. |
| Breakpoints | Mobile first with shared Tailwind breakpoints at 36, 48, 64 and 80 rem. Public navigation expands at 48 rem. Workspace sidebars expand at 64 rem. |
| Focus and targets | Preserve the 2 px `--ring` with 3 px offset and the 44 px minimum control height. The global skip link targets each layout’s main landmark. |
| Motion | Default feedback takes 160 ms with `--ease`. Skeletons use a brief pulse. The system reduces motion when requested by the OS. |
| Light and dark | Semantic colors resolve against the active color scheme. The theme follows system preference by default. The theme control saves the user’s choice on the device. |

Check new foreground and background pairings against WCAG AA thresholds. Use the raw Green and Amber as accents and the semantic status tokens for text.

## Reusable components

Components live under [web/src/components/ui](web/src/components/ui). Import from the component’s own module.

| Module | Components | Usage |
| --- | --- | --- |
| `controls` | Button, Field, Dropdown, SearchBar, FileUpload | Use one primary action for each decision. Provide field labels and describe validation errors. Upload uses a native file picker and leaves processing to the consumer. |
| `overlay` | Dialog, Drawer | Use for short decisions and supplementary controls. The native modal supports Escape, keyboard focus containment and return to its trigger. |
| `tooltip` | Tooltip | Connect the tooltip ID to the trigger with `aria-describedby`. Use it for supplemental hints. |
| `navigation` | Tabs, Pagination, Breadcrumbs | Tabs support the arrow keys, Home and End. Pagination is controlled by its caller. The last breadcrumb represents the current page. |
| `data` | Card, DataTable, ProgressBar, BarChart, Skeleton, State, NotificationItem | Label progress and charts. Tables retain their headings and can scroll independently. Charts include a textual data series for assistive technology. Provide a recovery action with an error state when one exists. |

## Layouts

| Route | Layout |
| --- | --- |
| `/` | Public navigation, compact brand masthead, an editorial hero and learning-path previews. |
| `/student/` | Student workspace with a learning summary and a direct route to the sample lesson. |
| `/instructor/` | Instructor workspace with a course table and review activity. |
| `/admin/` | Admin workspace with the live Phase 0 API status and placeholder activity. |
| `/learn/` | Focus layout with a constrained reading width, no workspace sidebar and an explicit exit action. |

The student, instructor and admin layouts share the responsive shell. Narrow screens use a navigation drawer. Workspace content is illustrative and public at this stage. Authentication, authorization and business workflows can be added when product modules are implemented.

## Development showcase

Run `npm run dev` from `web/` and open `/design-system/`. The showcase exercises the component states, layout links and theme switch. The development server resolves the showcase’s `page.dev.tsx` extension. Production exports omit that route and its navigation link.

Run `npm run lint`, `npm run format:check`, `npm test`, `npm run build` and `npm run typecheck`. Verify the showcase with keyboard-only navigation and both color themes when modifying shared components.
