import type { OperatorsResponse } from "@crawlward/shared";
import { __, sprintf } from "@wordpress/i18n";
import { api } from "../api.js";
import { Link, useRoute } from "../app/route.js";
import { Loaded } from "../app/useLoad.js";
import { useStats } from "../app/useStats.js";
import { formatNumber } from "../format.js";
import { ratioText } from "../logic/ratio.js";
import { Access } from "../parts/Access.js";
import { NoBotList } from "../parts/NoBotList.js";
import { DataTable } from "../parts/DataTable.js";
import type { Column } from "../parts/DataTable.js";
import { Period } from "../parts/Period.js";
import { Sent, visitorsNote } from "../parts/Sent.js";
import { SuggestionActions } from "../parts/SuggestionActions.js";
import { accessText, purposeName } from "../words.js";

type Company = OperatorsResponse["operators"][number];

const nameOf = (company: Company): string => (company.grouped ? __("Unidentified bots", "crawlward") : company.name);

export function Companies() {
  const [{ days }] = useRoute();
  const load = useStats(String(days), () => api.operators(days));
  return (
    <>
      <Period />
      <section className="cw-card">
        <h2>{__("What does each company do here?", "crawlward")}</h2>
        <Loaded load={load}>{(data) => <Table data={data} reload={load.reload} />}</Loaded>
      </section>
    </>
  );
}

function Name({ company }: { company: Company }) {
  return (
    <>
      {nameOf(company)}
      {company.grouped && <small>{__("Many unrelated bots, not one company", "crawlward")}</small>}
    </>
  );
}

function Visits({ company }: { company: Company }) {
  return (
    <>
      {formatNumber(company.ai_visits)}
      {company.search_visits > 0 && (
        <small>
          {
            /* translators: %s: number of visits */
            sprintf(__("+ %s by its search engine", "crawlward"), formatNumber(company.search_visits))
          }
        </small>
      )}
    </>
  );
}

function Table({ data: { meta, bot_list, operators, suggestions }, reload }: { data: OperatorsResponse; reload: () => void }) {
  if (!bot_list) return <NoBotList />;
  if (operators.length === 0) return <p>{__("No bots in this period. They show up here as they visit.", "crawlward")}</p>;
  const action = (company: Company) => {
    const suggestion = suggestions.find((s) => s.operator_id === company.operator_id);
    return suggestion && <SuggestionActions suggestion={suggestion} enforcement={meta.enforcement} onDone={reload} onStale={reload} />;
  };
  const columns: Column<Company>[] = [
    { id: "name", label: __("Company", "crawlward"), value: nameOf, render: (c) => <Name company={c} /> },
    { id: "ai_visits", label: __("AI visits", "crawlward"), numeric: true, value: (c) => c.ai_visits, render: (c) => <Visits company={c} /> },
    { id: "read", label: __("Pages read", "crawlward"), numeric: true, value: (c) => c.ratio?.read ?? -1, render: (c) => (c.ratio ? formatNumber(c.ratio.read) : "—") },
    { id: "visits", label: __("Visitors sent", "crawlward"), numeric: true, value: (c) => c.ratio?.visits ?? -1, render: (c) => <Sent row={c.ratio} counting={meta.counting} /> },
    { id: "ratio", label: __("Pages per visitor", "crawlward"), numeric: true, value: (c) => c.ratio?.ratio ?? -1, render: (c) => ratioText(c.ratio, meta.counting).perVisitor },
    { id: "access", label: __("Access", "crawlward"), render: (c) => <span className="cw-nowrap">{accessText(c.policy, meta.enforcement.on)}</span> },
    { id: "action", label: __("Suggestion", "crawlward"), hideLabel: true, render: action },
  ];
  return (
    <>
      <p>{__("Open a company to see its bots and decide about each one.", "crawlward")}</p>
      <DataTable
        caption={__("Companies", "crawlward")}
        hideCaption
        rows={operators}
        rowKey={(company) => company.operator_id}
        details={{ render: (company) => <Bots company={company} meta={meta} reload={reload} /> }}
        columns={columns}
      />
      <p className="cw-footnote">{visitorsNote()}</p>
    </>
  );
}

function Bots({ company, meta, reload }: { company: Company; meta: OperatorsResponse["meta"]; reload: () => void }) {
  /* translators: %s: company */
  const caption = sprintf(__("Bots of %s", "crawlward"), nameOf(company));
  return (
    <>
      <DataTable
        caption={caption}
        hideCaption
        rows={company.bots}
        rowKey={(bot) => bot.id}
        columns={[
          { id: "name", label: __("Bot", "crawlward"), render: (bot) => <Link to={{ tab: "bots", bot: bot.id }}>{bot.name}</Link> },
          { id: "purpose", label: __("Purpose", "crawlward"), render: (bot) => purposeName(bot.category) },
          { id: "visits", label: __("Visits", "crawlward"), numeric: true, render: (bot) => formatNumber(bot.visits) },
          { id: "access", label: __("Access", "crawlward"), render: (bot) => <Access bot={bot} enforcement={meta.enforcement} onChange={reload} /> },
        ]}
      />
      <p className="cw-footnote">
        {
          /* translators: 1: number of blocked visits, 2: number of visits by fake bots */
          sprintf(__("Blocked visits: %1$s. Fake bots using one of these names: %2$s.", "crawlward"), formatNumber(company.blocked), formatNumber(company.fake))
        }
      </p>
    </>
  );
}
