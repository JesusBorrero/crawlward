import type { HealthResponse } from "@crawlward/shared";
import { ToggleControl } from "@wordpress/components";
import { __, sprintf } from "@wordpress/i18n";
import { api } from "../api.js";
import { useShared } from "../app/shared.js";
import { useAction } from "../app/useAction.js";
import { ago, formatList, formatNumber } from "../format.js";
import { repair } from "../logic/repair.js";
import { cachedAdvice } from "../logic/warnings.js";
import { CHECK_RESULT, checkText, EXCLUDE_YOURSELF } from "../words.js";
import { ActionError } from "./ErrorView.js";
import { HealthSection } from "./HealthSection.js";

type Cache = HealthResponse["cache"];
type Adapter = Cache["adapters"][number];
type Page = Cache["selftest"]["pages"][number];

/** What the owner of one plugin has to know; shown only while that plugin is active. */
const NOTE: Record<string, () => string> = {
  "wp-super-cache": () => __('WP Super Cache: this works with its "Simple" delivery, not with "Expert".', "crawlward"),
  "wp-fastest-cache": () => __("WP Fastest Cache: our entries appear on its Exclude screen. 14 bots with a space in their name still get cached pages.", "crawlward"),
  "litespeed-cache": () => __("LiteSpeed Cache: the free OpenLiteSpeed server ignores this setting, so bots still get cached pages there.", "crawlward"),
  "w3-total-cache": () => __("W3 Total Cache: if your server runs nginx, it has to be reloaded once after this change. Your host can do that.", "crawlward"),
};

export function CacheSection({ cache, onChange }: { cache: Cache; onChange: (health: HealthResponse) => void }) {
  const { selftest, adapters, hosts } = cache;
  const cached = selftest.result === "cached";
  const advice = cached && hosts.length > 0 ? cachedAdvice([], hosts).text : null;
  return (
    <HealthSection title={__("Seeing every visit", "crawlward")} anchor="cw-visits" state={CHECK_RESULT[selftest.result]()} time={selftest.time} check="cache" onChange={onChange}>
      <p>{__("If a stored copy of a page answers, the visit never reaches us. We test this by visiting your own pages as a bot.", "crawlward")}</p>
      {advice && <p>{advice}</p>}
      {selftest.pages.length > 0 && (
        <details>
          <summary>{__("Tested pages", "crawlward")}</summary>
          <ul className="cw-list">
            {selftest.pages.map((page) => (
              <li key={page.url}>{pageText(page)}</li>
            ))}
          </ul>
        </details>
      )}
      {cache.multisite_unsupported ? (
        <p>{EXCLUDE_YOURSELF()}</p>
      ) : (
        <Switch cache={cache} onChange={onChange} />
      )}
      {adapters.map((adapter) => (
        <Plugin key={adapter.id} adapter={adapter} />
      ))}
      {adapters.map((adapter) => adapter.active && NOTE[adapter.id] && <p key={adapter.id}>{NOTE[adapter.id]!()}</p>)}
      <p className="cw-footnote">
        {__("Search engines still get cached pages, so their numbers are lower than reality.", "crawlward")}{" "}
        {__("This test may not have passed through a CDN such as Cloudflare, so its cache is not covered.", "crawlward")}
      </p>
    </HealthSection>
  );
}

/** The worst of the two visits to a page. */
function pageText({ url, results }: Page): string {
  const worst = (["cached", "error", "unknown"] as const).find((result) => results.some((visit) => visit.result === result)) ?? "ok";
  const http = results.find((visit) => visit.result === worst)?.http ?? 0;
  switch (worst) {
    case "ok":
      /* translators: %s: address of a page */
      return sprintf(__("%s: the visit reached us", "crawlward"), url);
    case "cached":
      /* translators: %s: address of a page */
      return sprintf(__("%s: a stored copy answered", "crawlward"), url);
    default:
      return http > 0
        ? /* translators: 1: address of a page, 2: number of an HTTP status, such as 503 */
          sprintf(__("%1$s: could not be tested (the server answered %2$s)", "crawlward"), url, String(http))
        : /* translators: %s: address of a page */
          sprintf(__("%s: could not be tested", "crawlward"), url);
  }
}

function Switch({ cache: { enabled, adapters }, onChange }: { cache: Cache; onChange: (health: HealthResponse) => void }) {
  const { say } = useShared();
  const { run, busy, error } = useAction();
  const plugins = adapters.filter((adapter) => adapter.active).map((adapter) => adapter.name);
  const turn = (on: boolean) =>
    run({
      send: async () => {
        if (on) return repair("cache_switch");
        await api.saveSettings({ cache_autoconfig: false });
        return { outcome: "off", health: await api.health() };
      },
      onDone: ({ outcome, health }) => {
        say(on ? checkText("cache", outcome) : __("Saved. Our changes are undone.", "crawlward"));
        onChange(health);
      },
    });
  const help =
    plugins.length > 0
      ? /* translators: %s: names of cache plugins */
        sprintf(__("Changes the settings of %s so that AI bots reach us. Readers and search engines keep the fast pages. Switching it off undoes this.", "crawlward"), formatList(plugins))
      : __("None of the cache plugins we can configure is active: WP Rocket, LiteSpeed Cache, W3 Total Cache, WP Super Cache and WP Fastest Cache. If you add one later, we set it up.", "crawlward");
  return (
    <>
      <ToggleControl
        label={__("Keep my cache plugin configured", "crawlward")}
        help={busy ? __("Working… this can take half a minute", "crawlward") : help}
        checked={enabled}
        disabled={busy}
        onChange={turn}
        __nextHasNoMarginBottom
      />
      <ActionError error={error} />
    </>
  );
}

function Plugin({ adapter: { name, active, error, applied, added_count, pending_revert } }: { adapter: Adapter }) {
  if (pending_revert && !active) {
    /* translators: %s: name of a cache plugin */
    return <p>{sprintf(__("%s: our changes will be undone when the plugin is active again.", "crawlward"), name)}</p>;
  }
  if (!active) return null;
  if (error) {
    return (
      <div>
        {/* translators: %s: name of a cache plugin */}
        <p>{sprintf(__("%s could not be configured. Some bot visits may stay hidden.", "crawlward"), name)}</p>
        <details>
          <summary>{__("Details", "crawlward")}</summary>
          <p>{error}</p>
        </details>
      </div>
    );
  }
  if (added_count === 0 || applied === null) return null;
  return (
    <p>
      {
        /* translators: 1: name of a cache plugin, 2: number of bot names, 3: e.g. "2 hours ago" */
        sprintf(__("%1$s: configured for %2$s bot names, %3$s.", "crawlward"), name, formatNumber(added_count), ago(applied))
      }
    </p>
  );
}
