import type { AdminRatioRow, AdminSuggestion, OverviewResponse, SuggestionsResponse } from "@crawlward/shared";
import { __, sprintf } from "@wordpress/i18n";
import { api } from "../api.js";
import { Link, useRoute } from "../app/route.js";
import { Loaded } from "../app/useLoad.js";
import { useStats } from "../app/useStats.js";
import { ago, formatNumber } from "../format.js";
import { headline, UNIDENTIFIED } from "../logic/headline.js";
import { ratioText } from "../logic/ratio.js";
import { overviewWarnings } from "../logic/warnings.js";
import { DataTable } from "../parts/DataTable.js";
import { Period } from "../parts/Period.js";
import { ReadBar } from "../parts/ReadBar.js";
import { Sent, visitorsNote } from "../parts/Sent.js";
import { SuggestionActions } from "../parts/SuggestionActions.js";
import { WarningNote } from "../parts/WarningNote.js";
import { CHECK_RESULT } from "../words.js";

interface Handlers {
  answered: (answer: SuggestionsResponse) => void;
  reload: () => void;
}

export function Overview() {
  const [{ days }] = useRoute();
  const load = useStats(String(days), () => api.overview(days));
  return (
    <>
      <Period />
      <Loaded load={load}>
        {(overview) => (
          <View
            overview={overview}
            reload={load.reload}
            answered={({ suggestions, enforcement }) => {
              load.set({ ...overview, suggestions, meta: { ...overview.meta, enforcement } });
              load.reload();
            }}
          />
        )}
      </Loaded>
    </>
  );
}

function View({ overview, answered, reload }: { overview: OverviewResponse } & Handlers) {
  const { meta, totals, operators, coverage } = overview;
  const { title, detail, suggestion } = headline(overview);
  const { first, more } = overviewWarnings(overview.warnings);
  return (
    <>
      {first && (
        <WarningNote warning={first} onFixed={reload}>
          {more > 0 && (
            <p>
              <Link to={{ tab: "health" }}>
                {
                  /* translators: %s: number of other problems */
                  sprintf(__("and %s more", "crawlward"), formatNumber(more))
                }
              </Link>
            </p>
          )}
        </WarningNote>
      )}
      <section className="cw-card cw-headline">
        <h2>{title}</h2>
        {detail && <p>{detail}</p>}
        {suggestion && <SuggestionActions key={suggestion.operator_id} card suggestion={suggestion} enforcement={meta.enforcement} onDone={answered} onStale={reload} />}
      </section>
      {operators.length > 0 && <Companies overview={overview} inCard={suggestion} answered={answered} reload={reload} />}
      {meta.data_since !== null && <Figures totals={totals} />}
      <p className="cw-footnote">
        {CHECK_RESULT[coverage.result]()} {coverage.result !== "ok" && <Link to={{ tab: "health" }}>{__("See Health", "crawlward")}</Link>}{" "}
        {meta.updated_at === null
          ? __("Not updated yet.", "crawlward")
          : /* translators: %s: e.g. "2 minutes ago" */
            sprintf(__("Updated %s.", "crawlward"), ago(meta.updated_at))}
      </p>
    </>
  );
}

/** The companies that read most; the suggestion already in the card is not repeated. */
function Companies({ overview: { meta, operators, suggestions }, inCard, answered, reload }: { overview: OverviewResponse; inCard: AdminSuggestion | null } & Handlers) {
  const max = Math.max(...operators.map((row) => row.read));
  const action = (row: AdminRatioRow) => {
    const suggestion = suggestions.find((s) => s.operator_id === row.operator_id && s !== inCard);
    return suggestion && <SuggestionActions suggestion={suggestion} enforcement={meta.enforcement} onDone={answered} onStale={reload} />;
  };
  return (
    <section className="cw-card">
      <DataTable
        caption={__("Who reads you, and who sends readers back", "crawlward")}
        rows={operators}
        rowKey={(row) => row.operator_id}
        columns={[
          { id: "name", label: __("Company", "crawlward"), render: (row) => (row.operator_id === UNIDENTIFIED ? __("Unidentified bots", "crawlward") : row.name) },
          { id: "read", label: __("Pages read", "crawlward"), numeric: true, render: (row) => <ReadBar value={row.read} max={max} /> },
          { id: "visits", label: __("Visitors sent", "crawlward"), numeric: true, render: (row) => <Sent row={row} counting={meta.counting} /> },
          { id: "ratio", label: __("Pages per visitor", "crawlward"), numeric: true, render: (row) => ratioText(row, meta.counting).perVisitor },
          { id: "action", label: __("Suggestion", "crawlward"), hideLabel: true, render: action },
        ]}
      />
      <div className="cw-below">
        <Link to={{ tab: "companies" }}>{__("All companies", "crawlward")}</Link>
        <span>{visitorsNote()}</span>
      </div>
    </section>
  );
}

function Figures({ totals }: { totals: OverviewResponse["totals"] }) {
  const figures = [
    [__("AI bot visits", "crawlward"), totals.ai_visits, __("Real AI bots, including visits we blocked.", "crawlward")],
    [__("Search engine visits", "crawlward"), totals.search_visits, __("Google, Bing and other search engines.", "crawlward")],
    [__("Fake bots", "crawlward"), totals.fake, __("Used the name of a known bot, but came from somewhere else.", "crawlward")],
    [__("Blocked", "crawlward"), totals.blocked, __("Turned away by your rules. Can include fake bots.", "crawlward")],
  ] as const;
  return (
    <dl className="cw-figures">
      {figures.map(([label, value, text]) => (
        <div className="cw-card" key={label}>
          <dt>{label}</dt>
          <dd>{formatNumber(value)}</dd>
          <dd>{text}</dd>
        </div>
      ))}
    </dl>
  );
}
