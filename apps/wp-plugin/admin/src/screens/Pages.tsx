import type { AdminMeta, Category, PagesResponse } from "@crawlward/shared";
import { __, sprintf } from "@wordpress/i18n";
import { api } from "../api.js";
import { Link, useRoute } from "../app/route.js";
import { Loaded } from "../app/useLoad.js";
import { useStats } from "../app/useStats.js";
import { formatDay, formatNumber } from "../format.js";
import { DataTable } from "../parts/DataTable.js";
import { Period } from "../parts/Period.js";
import { ReadBar } from "../parts/ReadBar.js";
import { visitorsNote } from "../parts/Sent.js";
import { purposeName } from "../words.js";

type ReadPage = PagesResponse["pages"][number];
type Address = Pick<ReadPage, "path" | "label" | "url">;

export function Pages() {
  const [{ days }] = useRoute();
  const load = useStats(String(days), () => api.pages(days));
  return (
    <>
      <Period />
      <Loaded load={load}>{(data) => <View data={data} />}</Loaded>
    </>
  );
}

function Page({ page }: { page: Address }) {
  if (page.path === "") return <>{__("Other pages", "crawlward")}</>;
  return (
    <a href={page.url} target="_blank" rel="noreferrer">
      {page.path === "/" ? __("Home page (/)", "crawlward") : page.label}
    </a>
  );
}

function Purposes({ reads }: { reads: ReadPage["by_category"] }) {
  const shown = (Object.entries(reads) as [Category, number][]).filter(([, count]) => count > 0);
  return (
    <ul className="cw-purposes">
      {shown.map(([category, count]) => (
        <li key={category}>{`${purposeName(category)}: ${formatNumber(count)}`}</li>
      ))}
    </ul>
  );
}

/** Nobody came, or nobody was counted: not the same. */
function NoVisitors({ counting }: { counting: AdminMeta["counting"] }) {
  const health = <Link to={{ tab: "health" }}>{__("See Health", "crawlward")}</Link>;
  switch (counting) {
    case "working":
      return <p>{__("No visitors from AI companies in this period.", "crawlward")}</p>;
    case "off":
      return (
        <p>
          {__("Counting is off, so we can't tell.", "crawlward")} <Link to={{ tab: "settings" }}>{__("Settings", "crawlward")}</Link>
        </p>
      );
    case "broken":
      return (
        <p>
          {__("Not counted: counting is broken.", "crawlward")} {health}
        </p>
      );
    case "unconfirmed":
      return (
        <p>
          {__("No visitors seen so far, but we could not test the counting.", "crawlward")} {health}
        </p>
      );
  }
}

function View({ data: { meta, pages, visited, report_period } }: { data: PagesResponse }) {
  const max = Math.max(0, ...pages.map((page) => page.reads));
  /* translators: 1 and 2: dates such as "Dec 6" */
  const period = sprintf(__("%1$s to %2$s. Links open in a new tab.", "crawlward"), formatDay(report_period.from), formatDay(report_period.to));
  const name = { id: "page", label: __("Page", "crawlward"), render: (page: Address) => <Page page={page} /> };
  return (
    <>
      {(pages.length > 0 || visited.length > 0) && <p>{period}</p>}
      <section className="cw-card">
        <h2>{__("Most read by AI bots", "crawlward")}</h2>
        {pages.length === 0 ? (
          <p>{__("No AI bot read a page in this period.", "crawlward")}</p>
        ) : (
          <DataTable
            caption={__("Most read by AI bots", "crawlward")}
            hideCaption
            rows={pages}
            rowKey={(page) => page.path}
            details={{ label: __("Purposes", "crawlward"), render: (page) => <Purposes reads={page.by_category} /> }}
            columns={[
              name,
              { id: "reads", label: __("Reads", "crawlward"), numeric: true, render: (page) => <ReadBar value={page.reads} max={max} /> },
              { id: "visits", label: __("Visitors from AI", "crawlward"), numeric: true, render: (page) => (page.visits === null ? __("not counted", "crawlward") : formatNumber(page.visits)) },
            ]}
          />
        )}
      </section>
      <section className="cw-card">
        <h2>{__("Pages that received AI visitors", "crawlward")}</h2>
        {visited.length === 0 ? (
          <NoVisitors counting={meta.counting} />
        ) : (
          <DataTable
            caption={__("Pages that received AI visitors", "crawlward")}
            hideCaption
            rows={visited}
            rowKey={(page) => page.path}
            columns={[name, { id: "visits", label: __("Visitors", "crawlward"), numeric: true, render: (page) => formatNumber(page.visits) }]}
          />
        )}
        <p className="cw-footnote">{visitorsNote()}</p>
      </section>
    </>
  );
}
