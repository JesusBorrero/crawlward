export const TABS = ["overview", "companies", "bots", "pages", "rules", "health", "settings"] as const;
export type Tab = (typeof TABS)[number];
