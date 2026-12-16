import type { AdminMeta, AdminRatioRow } from "@crawlward/shared";
import { __ } from "@wordpress/i18n";
import { formatNumber, formatRatio, sinceText } from "../format.js";
import type { Tab } from "../route-types.js";

export interface RatioText {
  visits: string;
  perVisitor: string;
  notes: string[];
  /** Where the reason for a missing number can be changed. */
  link: Tab | null;
}

/** The words for "visitors sent" and "pages per visitor". What was not measured never looks like a number. */
export function ratioText(row: AdminRatioRow | null, counting: AdminMeta["counting"]): RatioText {
  const none = "—";
  if (!row) return { visits: none, perVisitor: none, notes: [], link: null };
  const about: string[] = [];
  if (row.search_excluded) about.push(__("without its search engine", "crawlward"));
  if (row.since) about.push(sinceText(row.since));
  const text = (visits: string, perVisitor = none, link: Tab | null = null, notes: string[] = []): RatioText => ({ visits, perVisitor, notes: [...notes, ...about], link });
  const unknown = (visits: string, link: Tab | null = null): RatioText => ({ visits, perVisitor: none, notes: [], link });

  switch (row.state) {
    case "tracking_off":
      return unknown(__("Counting is off", "crawlward"), "settings");
    case "not_measurable":
      return unknown(__("Can't be recognised", "crawlward"));
    case "not_working":
      return unknown(__("Not counted: counting is broken", "crawlward"), "health");
    case "unconfirmed":
      return text(formatNumber(0), none, "health", [__("not confirmed: we could not test the counting", "crawlward")]);
    case "no_visitors":
      return text(formatNumber(0), __("no visitors", "crawlward"));
    case "no_reads":
    case "ratio": {
      const missing = counting === "broken";
      return text(
        row.visits === null ? none : formatNumber(row.visits),
        row.state === "ratio" && row.ratio !== null ? formatRatio(row.ratio) : none,
        missing ? "health" : null,
        missing ? [__("visitors may be missing", "crawlward")] : [],
      );
    }
  }
}
