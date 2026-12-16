import type { BotResponse } from "@crawlward/shared";
import { __, sprintf } from "@wordpress/i18n";
import { api } from "../api.js";
import { Link, useRoute } from "../app/route.js";
import { Loaded } from "../app/useLoad.js";
import { useStats } from "../app/useStats.js";
import { formatDay, formatNumber } from "../format.js";
import { UNIDENTIFIED } from "../logic/headline.js";
import { Access } from "../parts/Access.js";
import { DailyChart, KINDS } from "../parts/DailyChart.js";
import { Period } from "../parts/Period.js";
import { purposeName, purposeText } from "../words.js";

/** One bot: who it is, what it may do, and its visits day by day. */
export function Bot({ id }: { id: string }) {
  const [{ days }] = useRoute();
  const load = useStats(String(days), () => api.bot(id, days));
  const back = (
    <p>
      <Link to={{ tab: "bots" }}>← {__("All bots", "crawlward")}</Link>
    </p>
  );
  if (load.error?.code === "crawlward_unknown_bot") {
    return (
      <section className="cw-card">
        <p>{__("We don't know this bot.", "crawlward")}</p>
        {back}
      </section>
    );
  }
  return (
    <>
      {back}
      <Period />
      <Loaded load={load}>{(data) => <View data={data} reload={load.reload} />}</Loaded>
    </>
  );
}

function View({ data: { bot, meta, series }, reload }: { data: BotResponse; reload: () => void }) {
  const known = bot.operator_id !== UNIDENTIFIED;
  const visited = series.some((day) => day.counts && Object.values(day.counts).some((n) => n > 0));
  const purpose = known
    ? /* translators: 1: purpose, such as "AI training", 2: company */
      sprintf(__("%1$s, by %2$s.", "crawlward"), purposeName(bot.category), bot.operator_name)
    : /* translators: %s: purpose, such as "AI training" */
      sprintf(__("%s, by a company we could not identify.", "crawlward"), purposeName(bot.category));
  return (
    <>
      <section className="cw-card cw-bot">
        <div>
          <h2>{bot.name}</h2>
          <p>
            {purpose} {purposeText(bot.category)}
          </p>
          {bot.docs_url && (
            <p>
              <a href={bot.docs_url} target="_blank" rel="noreferrer">
                {known
                  ? /* translators: %s: company */
                    sprintf(__("What %s says about it", "crawlward"), bot.operator_name)
                  : __("More about this bot", "crawlward")}
                <span className="screen-reader-text"> {__("(opens in a new tab)", "crawlward")}</span>
              </a>
            </p>
          )}
        </div>
        <Access bot={bot} enforcement={meta.enforcement} onChange={reload} />
      </section>
      <section className="cw-card">
        <h2>{__("Visits per day", "crawlward")}</h2>
        {visited ? (
          <>
            <DailyChart series={series} />
            <Unchecked bot={bot} />
            <Days series={series} />
          </>
        ) : (
          <p>{__("No visits in this period.", "crawlward")}</p>
        )}
      </section>
    </>
  );
}

/** Why some visits could not be checked: because of the company, or because of this site. */
function Unchecked({ bot }: { bot: BotResponse["bot"] }) {
  if (bot.unverifiable === 0) return null;
  if (bot.verifiable) {
    return (
      <p>
        {__("Some visits can't be checked: the company publishes its addresses, but your site did not see the bot's own address.", "crawlward")}{" "}
        <Link to={{ tab: "health" }}>{__("Check visitor addresses", "crawlward")}</Link>
      </p>
    );
  }
  const company = bot.operator_id === UNIDENTIFIED ? __("Its company", "crawlward") : bot.operator_name;
  /* translators: %s: company */
  return <p>{sprintf(__("%s does not publish this bot's addresses, so we can't check whether a visit is genuine.", "crawlward"), company)}</p>;
}

function Days({ series }: { series: BotResponse["series"] }) {
  const columns = [...KINDS, { id: "blocked", label: () => __("Blocked", "crawlward") }, { id: "read", label: () => __("Pages read", "crawlward") }] as const;
  return (
    <table className="cw-table cw-days-table">
      <caption className="screen-reader-text">{__("The same numbers as a table", "crawlward")}</caption>
      <thead>
        <tr>
          <th scope="col">{__("Day", "crawlward")}</th>
          {columns.map(({ id, label }) => (
            <th key={id} scope="col" className="is-number">
              {label()}
            </th>
          ))}
        </tr>
      </thead>
      <tbody>
        {[...series].reverse().map(({ day, counts }) => (
          <tr key={day}>
            <th scope="row">{formatDay(day)}</th>
            {counts ? (
              columns.map(({ id }) => (
                <td key={id} className="is-number">
                  {formatNumber(counts[id])}
                </td>
              ))
            ) : (
              <td colSpan={columns.length}>{__("not updated yet", "crawlward")}</td>
            )}
          </tr>
        ))}
      </tbody>
    </table>
  );
}
