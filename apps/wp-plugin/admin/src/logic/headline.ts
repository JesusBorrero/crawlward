import type { AdminSuggestion, OverviewResponse } from "@crawlward/shared";
import { __, _n, sprintf } from "@wordpress/i18n";
import { daysIn, formatDay, formatNumber, formatRatio, periodText } from "../format.js";

/** Days before ratios mean something; the server waits as long before it suggests anything. */
const LEARNING_DAYS = 7;
/** From this many pages per visitor the server suggests blocking. */
const MUCH = 100;
const SUGGESTION_DAYS = 30;
/** The registry's group for bots nobody claims. */
export const UNIDENTIFIED = "unknown";

export interface Headline {
  kind: "nothing" | "suggestion" | "turned_away" | "no_reads" | "learning" | "plain";
  title: string;
  detail: string | null;
  suggestion: AdminSuggestion | null;
}

const pages = (n: number): string =>
  /* translators: %s: number of pages */
  sprintf(_n("%s page", "%s pages", n, "crawlward"), formatNumber(n));
const visitors = (n: number): string =>
  n === 0
    ? __("no visitors", "crawlward")
    : /* translators: %s: number of visitors */
      sprintf(_n("%s visitor", "%s visitors", n, "crawlward"), formatNumber(n));

function suggested(suggestion: AdminSuggestion): Pick<Headline, "title" | "detail"> {
  const { name, reason, read, visits, ratio, period, search_excluded } = suggestion;
  const when = periodText(period, SUGGESTION_DAYS);
  const title =
    reason === "not_measurable"
      ? /* translators: 1: company, 2: e.g. "455 pages" */
        sprintf(__("%1$s read %2$s.", "crawlward"), name, pages(read))
      : /* translators: 1: company, 2: e.g. "1,240 pages", 3: e.g. "3 visitors" or "no visitors" */
        sprintf(__("%1$s read %2$s and sent you %3$s.", "crawlward"), name, pages(read), visitors(visits ?? 0));
  const detail =
    reason === "not_measurable"
      ? /* translators: %s: company */
        sprintf(__("We have no way to recognise visitors from %s, so we can't tell if it sends any.", "crawlward"), name)
      : reason === "ratio" && ratio !== null
        ? /* translators: 1: number of pages, 2: e.g. "in the last 30 days" or "since Dec 3" */
          sprintf(__("That is 1 visitor for every %1$s pages, %2$s.", "crawlward"), formatRatio(ratio), when)
        : /* translators: %s: e.g. "in the last 30 days" or "since Dec 3" */
          sprintf(__("Counted %s.", "crawlward"), when);
  return { title, detail: search_excluded ? `${detail} ${__("Its search engine is not included.", "crawlward")}` : detail };
}

const soFar = (read: number): string =>
  /* translators: %s: e.g. "212 pages" */
  sprintf(__("So far, AI bots read %s.", "crawlward"), pages(read));
const visitorsMissing = (): string => __("Some visitors may be missing, because counting is broken. Health says more.", "crawlward");

/** Whole sentences, as in the weekly email, so that they can be translated. */
function turnedAwayTitle(total: number, who: OverviewResponse["turned_away"]): string {
  const n = formatNumber(total);
  const name = who?.name ?? "";
  switch (who && `${who.type}/${who.share}`) {
    case "company/all":
      /* translators: 1: number of visits, 2: company */
      return sprintf(_n("Crawlward turned away %1$s bot visit, from %2$s.", "Crawlward turned away %1$s bot visits, all of them from %2$s.", total, "crawlward"), n, name);
    case "company/most":
      /* translators: 1: number of visits, 2: company */
      return sprintf(_n("Crawlward turned away %1$s bot visit, most of them from %2$s.", "Crawlward turned away %1$s bot visits, most of them from %2$s.", total, "crawlward"), n, name);
    case "fakes/all":
      /* translators: %s: number of visits */
      return sprintf(_n("Crawlward turned away %s bot visit, from a fake bot.", "Crawlward turned away %s bot visits, all of them fake bots.", total, "crawlward"), n);
    case "fakes/most":
      /* translators: %s: number of visits */
      return sprintf(_n("Crawlward turned away %s bot visit, most of them fake bots.", "Crawlward turned away %s bot visits, most of them fake bots.", total, "crawlward"), n);
    case "fakes_as/all":
      /* translators: 1: number of visits, 2: company whose name they used */
      return sprintf(_n("Crawlward turned away %1$s bot visit, from a fake bot posing as %2$s.", "Crawlward turned away %1$s bot visits, all of them fakes posing as %2$s.", total, "crawlward"), n, name);
    case "fakes_as/most":
      /* translators: 1: number of visits, 2: company whose name they used */
      return sprintf(_n("Crawlward turned away %1$s bot visit, most of them fakes posing as %2$s.", "Crawlward turned away %1$s bot visits, most of them fakes posing as %2$s.", total, "crawlward"), n, name);
    default:
      /* translators: %s: number of visits */
      return sprintf(_n("Crawlward turned away %s bot visit.", "Crawlward turned away %s bot visits.", total, "crawlward"), n);
  }
}

/** When, who came most if no one sent most of them, then what the headline would have said without blocking. */
function turnedAwayDetail(overview: OverviewResponse, learning: boolean): string {
  const { meta, totals, turned_away: who } = overview;
  const parts = [
    meta.data_since !== null && meta.data_since > meta.period.from
      ? /* translators: %s: a date such as "Dec 3" */
        sprintf(__("Since %s.", "crawlward"), formatDay(meta.data_since))
      : /* translators: %s: number of days, 7 or 30 */
        sprintf(__("In the last %s days.", "crawlward"), formatNumber(meta.period.days)),
  ];
  if (who?.type === "top") {
    /* translators: 1: company, 2: number of visits */
    parts.push(sprintf(_n("%1$s was turned away most: %2$s visit.", "%1$s was turned away most: %2$s visits.", who.count, "crawlward"), who.name ?? "", formatNumber(who.count)));
  }
  if (totals.ai_read > 0) {
    const { title, detail } = plain(overview);
    parts.push(learning ? soFar(totals.ai_read) : title);
    if (!learning && detail === visitorsMissing()) parts.push(detail);
  }
  return parts.join(" ");
}

function plain({ operators, totals, meta }: OverviewResponse): Pick<Headline, "title" | "detail"> {
  const first = operators.find((row) => row.operator_id !== UNIDENTIFIED && row.read > 0);
  const known = first && (first.state === "ratio" || first.state === "no_visitors");
  const title = !first
    ? /* translators: %s: e.g. "212 pages" */
      sprintf(__("AI bots read %s.", "crawlward"), pages(totals.ai_read))
    : known
      ? /* translators: 1: company, 2: e.g. "320 pages", 3: e.g. "41 visitors" or "no visitors" */
        sprintf(__("%1$s reads you most: %2$s, and it sent %3$s.", "crawlward"), first.name, pages(first.read), visitors(first.visits ?? 0))
      : /* translators: 1: company, 2: e.g. "320 pages" */
        sprintf(__("%1$s reads you most: %2$s.", "crawlward"), first.name, pages(first.read));
  // Said only when it was measured for everyone in the table.
  const fair = meta.counting === "working" && operators.length > 0 && operators.every((row) => row.state === "ratio" && row.ratio !== null && row.ratio < MUCH);
  if (known && meta.counting === "broken") return { title, detail: visitorsMissing() };
  return { title, detail: fair ? __("None of these companies takes much more than it gives.", "crawlward") : null };
}

/** The sentence the Overview leads with: the first that applies. */
export function headline(overview: OverviewResponse): Headline {
  const { meta, totals, suggestions, ratio_period } = overview;
  if (meta.data_since === null) {
    return { kind: "nothing", title: __("No AI bot has visited yet.", "crawlward"), detail: __("That is normal on the first day. We are watching.", "crawlward"), suggestion: null };
  }
  const suggestion = suggestions[0];
  if (suggestion) return { kind: "suggestion", ...suggested(suggestion), suggestion };

  // The ratios start later than the period only when counting was restarted in it.
  const since = ratio_period.from > meta.period.from && ratio_period.from > meta.data_since ? ratio_period.from : meta.data_since;
  const learning = daysIn({ from: since, to: meta.period.to }) <= LEARNING_DAYS;
  if (totals.blocked > 0) {
    return { kind: "turned_away", title: turnedAwayTitle(totals.blocked, overview.turned_away), detail: turnedAwayDetail(overview, learning), suggestion: null };
  }
  if (totals.ai_read === 0) {
    const title = learning
      ? __("No AI bot has read a page yet.", "crawlward")
      : /* translators: %s: 7 or 30 */
        sprintf(__("No AI bot read your pages in the last %s days.", "crawlward"), formatNumber(meta.period.days));
    return { kind: "no_reads", title, detail: __("The figures below say who else came.", "crawlward"), suggestion: null };
  }
  if (learning) {
    return {
      kind: "learning",
      title: soFar(totals.ai_read),
      detail: __("Still learning: after 7 days we can tell who sends readers back.", "crawlward"),
      suggestion: null,
    };
  }
  return { kind: "plain", ...plain(overview), suggestion: null };
}
