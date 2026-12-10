export const channelLabels = {
  in_app: "In-app",
  email: "Email",
  whatsapp: "WhatsApp",
  web_push: "Web push",
  mobile_push: "Mobile push",
};

export const purposeLabels = {
  academy_updates: "Academy updates",
  learning_recovery: "Learning reminders",
  marketing: "Marketing and opportunities",
};

export type Channel = keyof typeof channelLabels;
