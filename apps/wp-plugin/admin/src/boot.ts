import type { AdminEnforcement } from "@crawlward/shared";

/** What PHP tells the app before its first request (Admin\Page::start()). */
export interface Boot {
  setupDone: boolean;
  /** Whether blocking is on when the page opens; every answer about visits or rules brings it up to date. */
  enforcement: AdminEnforcement;
  restUrl: string;
  readingUrl: string;
  permalinkUrl: string;
  /** Where WordPress keeps the site's email address. */
  generalUrl: string;
  /** Language of the person, e.g. `de-DE`. */
  locale: string;
}

declare global {
  interface Window {
    crawlwardAdmin: Boot;
  }
}

export const boot = (): Boot => window.crawlwardAdmin;
