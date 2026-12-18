import type { SettingsPatchRequest, SettingsResponse } from "@crawlward/shared";
import { Button, SelectControl, ToggleControl } from "@wordpress/components";
import { __, _n, sprintf } from "@wordpress/i18n";
import { useRef, useState } from "react";
import type { ReactNode } from "react";
import { api, download } from "../api.js";
import type { FileName } from "../api.js";
import { Link } from "../app/route.js";
import { useShared } from "../app/shared.js";
import { useAction } from "../app/useAction.js";
import { Loaded, useLoad } from "../app/useLoad.js";
import { formatNumber } from "../format.js";
import { saveFile } from "../logic/copy.js";
import { EmailPart } from "../parts/EmailPart.js";
import { ActionError } from "../parts/ErrorView.js";
import { Part } from "../parts/Part.js";
import { PingPart } from "../parts/PingPart.js";
import { SWITCHES } from "../words.js";

const DAYS = [7, 14, 30, 60, 90];

export function Settings() {
  const load = useLoad("settings", api.settings);
  // One after the other: the server writes all settings at once, so two changes at the same time could undo each other.
  const last = useRef<Promise<unknown>>(Promise.resolve());
  const send = (patch: SettingsPatchRequest) => {
    const mine = last.current.then(() => api.saveSettings(patch));
    last.current = mine.catch(() => {});
    return mine;
  };
  return (
    <Loaded load={load}>
      {(settings) => (
        <>
          <Part title={__("Settings", "crawlward")}>
            <p>{__("Every change here is saved at once.", "crawlward")}</p>
            {SWITCHES.map((name) => (
              <Switch key={name.id} {...name} settings={settings} send={send} onChange={load.set}>
                {name.id === "email_enabled" && <EmailPart on={settings.email_enabled} />}
                {name.id === "usage_ping" && <PingPart on={settings.usage_ping} />}
              </Switch>
            ))}
            <Days settings={settings} send={send} onChange={load.set} />
          </Part>
          <Downloads />
          <Part title={__("Setup", "crawlward")}>
            <p>{__("Go through the first steps once more. Your rules stay as they are unless you choose others.", "crawlward")}</p>
            <Link to={{ setup: true }} className="button">
              {__("Run setup again", "crawlward")}
            </Link>
          </Part>
          <Part title={__("Feedback", "crawlward")}>
            <p>{__("Tell us what works, what is missing or what goes wrong. Nothing is sent from here: the link opens the plugin's forum on WordPress.org.", "crawlward")}</p>
            <a href="https://wordpress.org/support/plugin/crawlward/" target="_blank" rel="noopener noreferrer">
              {__("Send feedback", "crawlward")}
              <span className="screen-reader-text">{__("(opens in a new tab)", "crawlward")}</span>
            </a>
          </Part>
        </>
      )}
    </Loaded>
  );
}

interface FieldProps {
  settings: SettingsResponse;
  send: typeof api.saveSettings;
  onChange: (settings: SettingsResponse) => void;
}

function useSave({ send, onChange }: FieldProps) {
  const { run, busy, error } = useAction();
  const save = (patch: SettingsPatchRequest) => run({ send: () => send(patch), done: __("Saved.", "crawlward"), onDone: ({ settings }) => onChange(settings) });
  return { save, busy, error };
}

function Switch({ id, label, help, children, ...field }: (typeof SWITCHES)[number] & FieldProps & { children: ReactNode }) {
  const { save, busy, error } = useSave(field);
  return (
    <div className="cw-setting">
      <ToggleControl label={label()} help={help()} checked={field.settings[id]} disabled={busy} onChange={(on) => save({ [id]: on })} __nextHasNoMarginBottom />
      <ActionError error={error} />
      {children}
    </div>
  );
}

function Days(field: FieldProps) {
  const { retention_days: current } = field.settings;
  const { confirm } = useShared();
  const { save, busy, error } = useSave(field);
  /* translators: %s: number of days */
  const text = (days: number) => sprintf(_n("%s day", "%s days", days, "crawlward"), formatNumber(days));
  const choose = async (days: number) => {
    const shorter = days < current;
    const ask = {
      title: __("Delete older single visits?", "crawlward"),
      /* translators: %s: e.g. "7 days" */
      body: sprintf(__("Single visits older than %s are deleted for good. Daily totals are kept.", "crawlward"), text(days)),
      confirmLabel: __("Delete older visits", "crawlward"),
      danger: true,
    };
    if (!shorter || (await confirm(ask))) await save({ retention_days: days });
  };
  return (
    <div className="cw-setting cw-narrow">
      <SelectControl
        label={__("Keep single visits for", "crawlward")}
        help={__("Daily totals are kept. A shorter time deletes older single visits for good.", "crawlward")}
        value={String(current)}
        disabled={busy}
        onChange={(value) => choose(Number(value))}
        options={[...new Set([...DAYS, current])].sort((a, b) => a - b).map((days) => ({ value: String(days), label: text(days) }))}
        __nextHasNoMarginBottom
      />
      <ActionError error={error} />
    </div>
  );
}

function DayField({ label, value, onChange }: { label: string; value: string; onChange: (day: string) => void }) {
  return (
    <label className="cw-day-field">
      {label}
      <input type="date" value={value} onChange={(event) => onChange(event.target.value)} />
    </label>
  );
}

function Downloads() {
  const [from, setFrom] = useState("");
  const [to, setTo] = useState("");
  const { run, busy, error } = useAction();
  const today = new Intl.DateTimeFormat("en-CA").format(); // YYYY-MM-DD
  const problem = from !== "" && to !== "" && from > to ? __("The first day is after the last one.", "crawlward") : from > today ? __("The first day is in the future.", "crawlward") : null;
  const start = (file: FileName) => run({ send: () => download(file, { from, to }), onDone: ({ content, name }) => saveFile(content, name) });
  const files = [
    ["bots", __("Bots (CSV)", "crawlward")],
    ["pages", __("Pages (CSV)", "crawlward")],
    ["visitors", __("Visitors (CSV)", "crawlward")],
  ] as const;
  return (
    <Part title={__("Download your data", "crawlward")}>
      <p>{__("Daily totals as tables for a spreadsheet. Leave the days empty to get everything.", "crawlward")}</p>
      <div className="cw-filters">
        <DayField label={__("From", "crawlward")} value={from} onChange={setFrom} />
        <DayField label={__("To", "crawlward")} value={to} onChange={setTo} />
      </div>
      {problem ? (
        <p role="alert">{problem}</p>
      ) : (
        <div className="cw-buttons">
          {files.map(([file, label]) => (
            <Button key={file} variant="secondary" disabled={busy} onClick={() => start(file)}>
              {label}
            </Button>
          ))}
        </div>
      )}
      <ActionError error={error} />
    </Part>
  );
}
