import type { HealthResponse } from "@crawlward/shared";
import { RadioControl } from "@wordpress/components";
import { __, _n, sprintf } from "@wordpress/i18n";
import { api } from "../api.js";
import { Link } from "../app/route.js";
import { useAction } from "../app/useAction.js";
import { Loaded, useLoad } from "../app/useLoad.js";
import { ago, formatNumber } from "../format.js";
import { CacheSection } from "../parts/CacheSection.js";
import { DataTable } from "../parts/DataTable.js";
import { ActionError } from "../parts/ErrorView.js";
import { HealthSection } from "../parts/HealthSection.js";
import { Part } from "../parts/Part.js";
import { WarningNote } from "../parts/WarningNote.js";
import { COUNTING_RESULT, llmsReason, LLMS_CHECK } from "../words.js";

interface SectionProps {
  health: HealthResponse;
  onChange: (health: HealthResponse) => void;
}

const unreadable = (): string => __("This could not be read from the database.", "crawlward");

export function Health() {
  const load = useLoad("health", api.health);
  return (
    <Loaded load={load}>
      {(health) => (
        <>
          <Problems health={health} onChange={load.set} />
          <CacheSection cache={health.cache} onChange={load.set} />
          <Counting health={health} onChange={load.set} />
          <Addresses health={health} reload={load.reload} />
          <Fakes health={health} />
          <BotList health={health} onChange={load.set} />
          <Files health={health} />
          <System health={health} />
        </>
      )}
    </Loaded>
  );
}

function Problems({ health: { warnings }, onChange }: SectionProps) {
  if (warnings.length === 0) {
    return (
      <section className="cw-card cw-headline is-good">
        <h2>{__("Everything is working", "crawlward")}</h2>
        <p>{__("Nothing needs your attention. The details are below.", "crawlward")}</p>
      </section>
    );
  }
  /* translators: %s: number of problems */
  const title = sprintf(_n("%s thing needs a look", "%s things need a look", warnings.length, "crawlward"), formatNumber(warnings.length));
  return (
    <Part title={title}>
      <div className="cw-problems">
        {warnings.map((warning) => (
          <WarningNote key={warning.code} warning={warning} onFixed={onChange} />
        ))}
      </div>
    </Part>
  );
}

function Counting({ health: { referrals }, onChange }: SectionProps) {
  const title = __("Counting visitors", "crawlward");
  const common = { title, anchor: "cw-counting", onChange };
  if (!referrals) return <HealthSection {...common} state={unreadable()} check="referrals" />;
  if (referrals.status === "off") {
    return (
      <HealthSection {...common} state={__("Counting is switched off.", "crawlward")}>
        <p>
          {__("Without it we can't compare what companies read with what they send back.", "crawlward")} <Link to={{ tab: "settings" }}>{__("Settings", "crawlward")}</Link>
        </p>
      </HealthSection>
    );
  }
  return (
    <HealthSection {...common} state={COUNTING_RESULT[referrals.result]()} time={referrals.time} check="referrals">
      {referrals.status === "unconfirmed" && <p>{__("We can't confirm it yet: a 0 may be wrong until the first visitor arrives.", "crawlward")}</p>}
      <p className="cw-footnote">{__("If your site tells browsers to block scripts (a content security policy), this test does not notice.", "crawlward")}</p>
    </HealthSection>
  );
}

const HEADERS = ["X-Forwarded-For", "X-Real-IP"] as const;

function Addresses({ health: { ip }, reload }: { health: HealthResponse; reload: () => void }) {
  const { run, busy, error } = useAction();
  const { visits, trusted_header, suggested_header } = ip;
  const choose = (value: string) =>
    run({
      send: () => api.saveSettings({ trusted_header: HEADERS.find((name) => name === value) ?? null }),
      done: __("Saved. This counts for new visits.", "crawlward"),
      onDone: reload,
    });
  const state = !visits
    ? unreadable()
    : visits.total === 0
      ? __("No visits in the last 7 days to judge by.", "crawlward")
      : visits.behind_proxy === 0
        ? __("We see the visitors' own addresses.", "crawlward")
        : /* translators: 1 and 2: numbers of visits */
          sprintf(__("%1$s of %2$s visits came through a proxy we don't know.", "crawlward"), formatNumber(visits.behind_proxy), formatNumber(visits.total));
  return (
    <HealthSection title={__("Visitor addresses", "crawlward")} anchor="cw-addresses" state={state} onChange={reload}>
      <p>{__("A bot is confirmed by its address. If your host or CDN stands in between, it passes the real address along in a header.", "crawlward")}</p>
      <fieldset disabled={busy}>
        <RadioControl
          label={__("Which address is the real one?", "crawlward")}
          selected={trusted_header ?? ""}
          onChange={choose}
          options={[
            { value: "", label: __("The one WordPress sees (most sites)", "crawlward") },
            ...HEADERS.map((name) => ({
              value: name,
              label:
                name === suggested_header
                  ? /* translators: %s: name of an HTTP header */
                    sprintf(__("%s (suggested)", "crawlward"), name)
                  : name,
            })),
          ]}
        />
      </fieldset>
      <p className="cw-footnote">{__("Choose a header only if your host or CDN sets it; otherwise anyone can fake an address.", "crawlward")}</p>
      <ActionError error={error} />
    </HealthSection>
  );
}

function Fakes({ health: { spoof_gate } }: { health: HealthResponse }) {
  const { on, companies } = spoof_gate;
  const active = on ? __("Blocked", "crawlward") : __("Can be blocked", "crawlward");
  return (
    <Part title={__("Fake bots", "crawlward")}>
      <p>
        <strong>{on ? __("Fake bots are blocked.", "crawlward") : __("Fake bots are counted, not blocked.", "crawlward")}</strong> <Link to={{ tab: "rules" }}>{__("Open Rules", "crawlward")}</Link>
      </p>
      <p>{__("Blocking starts per company, once one of its real bots has visited. That proves we see real addresses.", "crawlward")}</p>
      {companies === null ? (
        <p>{unreadable()}</p>
      ) : (
        companies.length > 0 && (
          <DataTable
            caption={__("Fake bots by company", "crawlward")}
            hideCaption
            rows={companies}
            rowKey={(company) => company.operator_id}
            columns={[
              { id: "name", label: __("Company", "crawlward"), render: (company) => company.name },
              { id: "state", label: __("Its fakes", "crawlward"), render: (company) => (company.state === "active" ? active : __("Waiting for a real visit", "crawlward")) },
              { id: "seen", label: __("Last real visit", "crawlward"), render: (company) => (company.last_verified === null ? __("none yet", "crawlward") : ago(company.last_verified)) },
              { id: "fake", label: __("Fakes in 7 days", "crawlward"), numeric: true, render: (company) => formatNumber(company.fake) },
            ]}
          />
        )
      )}
    </Part>
  );
}

function BotList({ health: { registry }, onChange }: SectionProps) {
  const { version, sync, last_sync, last_error, install_error, signed_build } = registry;
  const error = install_error ?? last_error;
  return (
    <HealthSection
      title={__("Bot list", "crawlward")}
      state={
        version === null
          ? __("There is no usable bot list, so no bot is recognised.", "crawlward")
          : /* translators: %s: version, such as 2026.12.11-1 */
            sprintf(__("Version %s", "crawlward"), version)
      }
      check="registry"
      onChange={onChange}
    >
      <p>
        {!signed_build ? (
          __("This build cannot download bot list updates. The list that came with the plugin is used.", "crawlward")
        ) : sync ? (
          last_sync === null ? (
            __("No update downloaded yet. The list that came with the plugin is used.", "crawlward")
          ) : (
            /* translators: %s: e.g. "2 hours ago" */
            sprintf(__("Last updated %s.", "crawlward"), ago(last_sync))
          )
        ) : (
          <>
            {__("Updates are switched off, so new bots are missed.", "crawlward")} <Link to={{ tab: "settings" }}>{__("Settings", "crawlward")}</Link>
          </>
        )}
      </p>
      {error && (
        <>
          <p>{__("The last update did not work. We try again by ourselves.", "crawlward")}</p>
          <details>
            <summary>{__("Details", "crawlward")}</summary>
            <p>{error}</p>
          </details>
        </>
      )}
    </HealthSection>
  );
}

function Files({ health: { robots, llms } }: { health: HealthResponse }) {
  const robotsText = {
    virtual: () => __("WordPress serves it, with our lines while blocking is on.", "crawlward"),
    physical: () => __("A real file on your server replaces ours.", "crawlward"),
    not_root: () => __("WordPress is not at the root of your domain, so it can't serve this file.", "crawlward"),
  };
  const llmsText = !llms.enabled ? __("Switched off.", "crawlward") : (llmsReason(llms) ?? (llms.check ? LLMS_CHECK[llms.check.result]() : __("Not tested yet.", "crawlward")));
  return (
    <Part title={__("robots.txt and llms.txt", "crawlward")}>
      <dl className="cw-facts">
        <dt>robots.txt</dt>
        <dd>{robotsText[robots.mode]()}</dd>
        <dt>llms.txt</dt>
        <dd>{llmsText}</dd>
      </dl>
      <p>
        <Link to={{ tab: "rules" }}>{__("Open Rules", "crawlward")}</Link>
      </p>
    </Part>
  );
}

function System({ health: { system } }: { health: HealthResponse }) {
  const { db_expected, db_installed, updated_at } = system;
  return (
    <Part title={__("System", "crawlward")}>
      <dl className="cw-facts">
        <dt>{__("Our database tables", "crawlward")}</dt>
        <dd>{db_installed === db_expected ? __("Up to date", "crawlward") : __("Not up to date. Deactivate and activate Crawlward; your data is kept.", "crawlward")}</dd>
        <dt>{__("Totals", "crawlward")}</dt>
        <dd>
          {updated_at === null
            ? __("Not updated yet", "crawlward")
            : /* translators: %s: e.g. "2 minutes ago" */
              sprintf(__("Updated %s", "crawlward"), ago(updated_at))}
        </dd>
      </dl>
    </Part>
  );
}
