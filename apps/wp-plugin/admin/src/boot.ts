/** What PHP tells the app before its first request (Admin\Page::start()). */
export interface Boot {
  setupDone: boolean;
  pageUrl: string;
  restUrl: string;
  readingUrl: string;
  permalinkUrl: string;
  /** Language of the person, e.g. `de-DE`. */
  locale: string;
}

declare global {
  interface Window {
    crawlwardAdmin: Boot;
  }
}

export const boot = (): Boot => window.crawlwardAdmin;
