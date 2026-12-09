export type ApiHealth = {
  data: {
    status: "ok";
  };
};

export type HealthState = "checking" | "online" | "offline";
