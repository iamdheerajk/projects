export const faq = [
  {
    question: "Do I need coding experience to start?",
    answer:
      "No. Web Development Foundations starts with HTML, CSS, and an editor. Each course outline lists its prerequisites so you can choose a suitable starting point.",
  },
  {
    question: "What will I build during a course?",
    answer:
      "Every course outline includes a project you can use to practice the skills it covers. The result could be a website, a browser app, a design prototype, or a repository that demonstrates your workflow.",
  },
  {
    question: "How do paid project opportunities work?",
    answer:
      "Some briefs may be paid. Eligibility depends on your demonstrated skills, the brief, and availability. Where an opportunity is offered, agree on scope, compensation, and deadlines before starting. Participation does not guarantee paid work or income.",
  },
  {
    question: "Does F5 Academy guarantee a job or internship?",
    answer:
      "No. Career development helps you explain your work, prepare for interviews, and build a portfolio. Jobs, internships, and paid projects depend on availability, eligibility, and individual selection.",
  },
  {
    question: "Can I enroll and pay online?",
    answer:
      "Online payment and paid enrollment are currently unavailable. Explore the course outlines or request course updates to hear about availability.",
  },
  {
    question: "How do I get help choosing a course?",
    answer:
      "Send an enquiry through our contact page. Tell us what you want to build and what you already know so we can understand your goals.",
  },
];

type Section = { heading: string; body: string; points?: string[] };
type Page = {
  title: string;
  description: string;
  sections: Section[];
  action?: { label: string; href: string };
  image?: string;
};

export const information: Record<string, Page> = {
  "learning-paths": {
    title: "Learning paths",
    description:
      "Follow a plan from your first lesson to a project you can explain, share, and improve.",
    sections: [
      {
        heading: "Build for the web",
        body: "Start with HTML and CSS, add interaction with JavaScript, and use Git to document your work.",
        points: [
          "Web Development Foundations",
          "JavaScript Essentials",
          "Git and Developer Workflow",
        ],
      },
      {
        heading: "Design a user experience",
        body: "Take a problem from a user flow to a clickable prototype. Turn your iterations and feedback into a portfolio case study.",
        points: [
          "UI/UX Design Fundamentals",
          "Prototype a small product flow",
          "Present the result as a case study",
        ],
      },
      {
        heading: "Choose a practical next step",
        body: "Read the prerequisites before choosing a course. If you have experience, start with the project that best matches the skill you want to demonstrate.",
      },
    ],
    action: { label: "Explore courses", href: "/courses/" },
  },
  projects: {
    title: "Project opportunities",
    description:
      "Practice with a brief, show your work, and explore Learn-to-Earn opportunities when they’re available.",
    image: "/academy-project.webp",
    sections: [
      {
        heading: "Build against a clear brief",
        body: "Start with a small, scoped project. Explain the problem, meet the brief’s requirements, and record how you tested and improved the outcome.",
      },
      {
        heading: "Example practice briefs",
        body: "These are examples of portfolio practice. Live briefs have their own selection process.",
        points: [
          "Website refresh: rebuild a small service website with accessible content and a working mobile layout.",
          "Workflow tool: prototype a task board that supports filtering and explains its data model.",
          "UX review: evaluate a sign-up flow and demonstrate a revised, testable prototype.",
        ],
      },
      {
        heading: "Show evidence of your skills",
        body: "Share a working demo or prototype, a brief write-up, and the reasoning behind your choices. Show how you respond to feedback and review.",
      },
      {
        heading: "Apply when you qualify",
        body: "Project opportunities depend on readiness, availability, and selection for a specific brief. Paid work is optional and never guaranteed. Review the agreement and compensation before accepting a paid brief.",
      },
    ],
    action: { label: "Ask about project opportunities", href: "/contact/" },
  },
  "career-development": {
    title: "Career development",
    description:
      "Translate what you’ve built into a portfolio, clearer applications, and better interview conversations.",
    image: "/academy-workshop.webp",
    sections: [
      {
        heading: "Make a portfolio that explains your work",
        body: "Lead with the problem you solved, the decisions you made, and a link to the outcome. Include relevant constraints and feedback.",
      },
      {
        heading: "Talk through your process",
        body: "Practice explaining a project in a few minutes. Highlight how you found and fixed an issue, what you learned, and what you would change next.",
      },
      {
        heading: "Evaluate opportunities",
        body: "Compare the skills you can demonstrate with a project brief, role, or internship. Availability and selection are independent of course participation.",
      },
    ],
    action: { label: "Discuss your learning goals", href: "/contact/" },
  },
  about: {
    title: "About F5 Academy",
    description:
      "A practical learning experience from F5 Coders for people who want to build and explain real work.",
    sections: [
      {
        heading: "Learn through practical work",
        body: "We organize course outlines around exercises and projects so learners have a tangible result to inspect, share, and improve.",
      },
      {
        heading: "Make progress visible",
        body: "We value clear explanations, thoughtful feedback, and evidence of skill. We help learners connect what they practice with the work they want to do.",
      },
      {
        heading: "Keep opportunities transparent",
        body: "Course participation does not promise paid work, internships, or employment. Eligibility and availability depend on each opportunity.",
      },
    ],
    action: { label: "Meet F5 Coders", href: "/about/f5-coders/" },
  },
  "workshops-internships": {
    title: "Workshops and internships",
    description:
      "Explore guided workshops and learn what internship readiness can look like.",
    image: "/academy-workshop.webp",
    sections: [
      {
        heading: "Workshops",
        body: "A workshop focuses on one task with a clear outcome, such as building a responsive page, using Git for review, or testing a prototype.",
      },
      {
        heading: "Internship readiness",
        body: "Prepare by completing relevant projects, documenting your decisions, and showing that you can respond to feedback. Openings and requirements vary by opportunity.",
      },
      {
        heading: "Ask about availability",
        body: "Use the enquiry form to ask about dates, formats, prerequisites, or available opportunities. A request does not reserve a place.",
      },
    ],
    action: { label: "Request workshop information", href: "/contact/" },
  },
  privacy: {
    title: "Privacy policy",
    description:
      "How F5 Academy handles information when you browse, create an account, or contact us.",
    sections: [
      {
        heading: "Information you provide",
        body: "Account registration collects your name, email address, and password. Passwords are stored as hashes. Course interest, newsletter, and contact forms collect the information you enter and any associated campaign identifiers.",
      },
      {
        heading: "How we use information",
        body: "We use account details to provide account access, form submissions to respond to requests, and newsletter records to manage subscriptions. Campaign parameters help us understand where an enquiry came from.",
      },
      {
        heading: "Cookies and browser storage",
        body: "An essential session cookie supports sign-in. Your theme preference stays on the device. Campaign parameters such as UTM tags or referral codes are stored for the browsing session and can accompany a submission. The site does not load a third-party analytics service by default.",
      },
      {
        heading: "Your choices and requests",
        body: "Use the Privacy and billing topic on the contact page for access, correction, deletion, or unsubscribe requests. Avoid including passwords or payment information in a message.",
      },
    ],
    action: { label: "Make a privacy request", href: "/contact/" },
  },
  terms: {
    title: "Terms and conditions",
    description:
      "How to use the F5 Academy website, its materials, and your account.",
    sections: [
      {
        heading: "Accounts and acceptable use",
        body: "Use accurate account information, keep your credentials private, and respect other learners’ privacy and work. Do not misuse the service or submit material you do not have rights to share.",
      },
      {
        heading: "Course information and opportunities",
        body: "Course outlines may change. Creating an account or submitting interest does not book a course place, create a project agreement, or guarantee a job, internship, paid work, or income.",
      },
      {
        heading: "Separate purchase or project terms",
        body: "If a paid offering becomes available, review the price, scope, cancellation terms, and any separate terms communicated before accepting or paying. Applicable legal rights still apply.",
      },
    ],
    action: { label: "Ask a question about the terms", href: "/contact/" },
  },
  "refund-policy": {
    title: "Refund policy",
    description:
      "Information about refunds and how to ask for billing support.",
    sections: [
      {
        heading: "Online course purchases",
        body: "Where checkout is available, a course purchase is a one-time payment. Your order shows the final price and access duration before you pay.",
      },
      {
        heading: "Requesting a refund",
        body: "Open the order in Purchase history and submit a refund request. Billing reviews requests under the terms supplied at purchase and your applicable legal rights. A confirmed full refund removes access from that purchase. A partial refund keeps the original access period. Other valid grants continue to apply.",
      },
    ],
    action: { label: "Contact billing support", href: "/contact/" },
  },
};

export const f5Coders: Page = {
  title: "About F5 Coders",
  description:
    "F5 Coders is the team behind F5 Academy’s practical approach to digital skills.",
  sections: [
    {
      heading: "From coding concepts to finished work",
      body: "F5 Coders brings a developer’s perspective to learning. The Academy uses small exercises, worked examples, and portfolio projects to connect concepts with everyday practice.",
    },
    {
      heading: "Learn, code, evolve",
      body: "Start with a clear goal, make something you can test, and use feedback to improve it. Those steps guide the learning experience at F5 Academy.",
    },
  ],
  action: { label: "Explore F5 Academy", href: "/about/" },
};
