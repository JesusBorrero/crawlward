import type { AdminBotRow, BotsResponse, Category } from "@crawlward/shared";
import { Button, SearchControl, SelectControl } from "@wordpress/components";
import { __, sprintf } from "@wordpress/i18n";
import { useState } from "react";
import { api } from "../api.js";
import { Link, useRoute } from "../app/route.js";
import { Loaded } from "../app/useLoad.js";
import { useStats } from "../app/useStats.js";
import { formatNumber } from "../format.js";
import { UNIDENTIFIED } from "../logic/headline.js";
import { Access } from "../parts/Access.js";
import { DataTable } from "../parts/DataTable.js";
import type { Column } from "../parts/DataTable.js";
import { Period } from "../parts/Period.js";
import { purposeName } from "../words.js";
import { Bot } from "./Bot.js";

const PURPOSES: Category[] = ["training", "ai_search", "user_fetch", "ai_other", "scraper", "seo_search"];

export function Bots() {
  const [{ bot }] = useRoute();
  return bot === null ? <List /> : <Bot id={bot} />;
}

function List() {
  const [{ days }] = useRoute();
  const load = useStats(String(days), () => api.bots(days));
  return (
    <>
      <Period />
      <section className="cw-card">
        <h2>{__("Which bots visit you?", "crawlward")}</h2>
        <Loaded load={load}>{(data) => <Table data={data} reload={load.reload} />}</Loaded>
      </section>
    </>
  );
}

const visits = (bot: AdminBotRow): number => bot.verified + bot.unverifiable;

function Visits({ bot }: { bot: AdminBotRow }) {
  return (
    <>
      {formatNumber(visits(bot))}
      {bot.fake > 0 && (
        <small>
          {
            /* translators: %s: number of visits */
            sprintf(__("+ %s fake", "crawlward"), formatNumber(bot.fake))
          }
        </small>
      )}
    </>
  );
}

function Table({ data: { bots, meta }, reload }: { data: BotsResponse; reload: () => void }) {
  const [search, setSearch] = useState("");
  const [purpose, setPurpose] = useState<Category | "">("");
  const [all, setAll] = useState(false);
  const known = bots.filter((bot) => bot.in_registry).length;

  if (known === 0) {
    return (
      <p>
        {__("There is no usable bot list, so no bot is recognised.", "crawlward")} <Link to={{ tab: "health" }}>{__("See Health", "crawlward")}</Link>
      </p>
    );
  }
  const wanted = search.trim().toLowerCase();
  const rows = bots.filter(
    (bot) =>
      (all || visits(bot) + bot.fake > 0) && (purpose === "" || bot.category === purpose) && `${bot.name} ${bot.operator_name}`.toLowerCase().includes(wanted),
  );
  const columns: Column<AdminBotRow>[] = [
    { id: "name", label: __("Bot", "crawlward"), value: (bot) => bot.name, render: (bot) => <Link to={{ bot: bot.id }}>{bot.name}</Link> },
    { id: "company", label: __("Company", "crawlward"), value: (bot) => bot.operator_name, render: (bot) => (bot.operator_id === UNIDENTIFIED ? __("Unidentified", "crawlward") : bot.operator_name) },
    { id: "purpose", label: __("Purpose", "crawlward"), value: (bot) => purposeName(bot.category), render: (bot) => purposeName(bot.category) },
    { id: "visits", label: __("Visits", "crawlward"), numeric: true, value: visits, render: (bot) => <Visits bot={bot} /> },
    { id: "read", label: __("Pages read", "crawlward"), numeric: true, value: (bot) => bot.read, render: (bot) => formatNumber(bot.read) },
    { id: "access", label: __("Access", "crawlward"), render: (bot) => <Access bot={bot} enforcement={meta.enforcement} onChange={reload} /> },
  ];
  const nothing = all
    ? __("No bot matches.", "crawlward")
    : wanted || purpose
      ? __("No bot that visited matches. Show all known bots to search those too.", "crawlward")
      : __("No bots in this period. They show up here as they visit.", "crawlward");
  return (
    <>
      <div className="cw-filters">
        <SearchControl label={__("Find a bot or company", "crawlward")} placeholder={__("Find a bot or company", "crawlward")} value={search} onChange={setSearch} __nextHasNoMarginBottom />
        <SelectControl
          label={__("Purpose", "crawlward")}
          value={purpose}
          onChange={(value) => setPurpose(value as Category | "")}
          options={[{ value: "", label: __("All purposes", "crawlward") }, ...PURPOSES.map((value) => ({ value, label: purposeName(value) }))]}
          __nextHasNoMarginBottom
        />
        <Button variant="link" onClick={() => setAll(!all)}>
          {all
            ? __("Show only bots that visited", "crawlward")
            : /* translators: %s: number of bots */
              sprintf(__("Show all %s known bots", "crawlward"), formatNumber(known))}
        </Button>
      </div>
      {rows.length === 0 ? (
        <p>{nothing}</p>
      ) : (
        <DataTable caption={__("Bots", "crawlward")} hideCaption rows={rows} rowKey={(bot) => bot.id} sort={{ by: "visits", down: true }} columns={columns} />
      )}
    </>
  );
}
