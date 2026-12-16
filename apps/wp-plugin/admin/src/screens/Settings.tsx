import type { SettingsPatchRequest, SettingsResponse } from "@crawlward/shared";
import { SelectControl, ToggleControl } from "@wordpress/components";
import { __, _n, sprintf } from "@wordpress/i18n";
import { useState } from "react";
import { api, downloadUrl } from "../api.js";
import { Link } from "../app/route.js";
import { useShared } from "../app/shared.js";
import { useAction } from "../app/useAction.js";
import { Loaded, useLoad } from "../app/useLoad.js";
import { formatNumber } from "../format.js";
import { ActionError } from "../parts/ErrorView.js";
import { Part } from "../parts/Part.js";
import { SWITCHES } from "../words.js";

const DAYS = [7, 14, 30, 60, 90];

export function Settings() {
  const load = useLoad("settings", api.settings);
  return (
    <Loaded load={load}>
      {(settings) => (
        <>
          <Part title={__("Settings", "crawlward")}>
            <p>{__("Every change here is saved at once.", "crawlward")}</p>
            {SWITCHES.map((name) => (
              <Switch key={name.id} {...name} settings={settings} onChange={load.set} />
            ))}
            <Days settings={settings} onChange={load.set} />
          </Part>
          <Downloads />
          <Part title={__("Setup", "crawlward")}>
            <p>{__("Go through the first steps once more. Your rules stay as they are unless you choose others.", "crawlward")}</p>
            <Link to={{ setup: true }} className="button">
              {__("Run setup again", "crawlward")}
            </Link>
          </Part>
        </>
      )}
    </Loaded>
  );
}

interface FieldProps {
  settings: SettingsResponse;
  onChange: (settings: SettingsResponse) => void;
}

function useSave(onChange: FieldProps["onChange"]) {
  const { run, busy, error } = useAction();
  const save = (patch: SettingsPatchRequest) => run({ send: () => api.saveSettings(patch), done: __("Saved.", "crawlward"), onDone: ({ settings }) => onChange(settings) });
  return { save, busy, error };
}

function Switch({ id, label, help, settings, onChange }: (typeof SWITCHES)[number] & FieldProps) {
  const { save, busy, error } = useSave(onChange);
  return (
    <div className="cw-setting">
      <ToggleControl label={label()} help={help()} checked={settings[id]} disabled={busy} onChange={(on) => save({ [id]: on })} __nextHasNoMarginBottom />
      <ActionError error={error} />
    </div>
  );
}

function Days({ settings: { retention_days: current }, onChange }: FieldProps) {
  const { confirm } = useShared();
  const { save, busy, error } = useSave(onChange);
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
  const reversed = from !== "" && to !== "" && from > to;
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
      {reversed ? (
        <p role="alert">{__("The first day is after the last one.", "crawlward")}</p>
      ) : (
        <div className="cw-buttons">
          {files.map(([file, label]) => (
            <a
              key={file}
              className="button"
              href={downloadUrl(file, { from, to })}
              onClick={(event) => {
                event.currentTarget.href = downloadUrl(file, { from, to }); // With the session key of this moment.
              }}
            >
              {label}
            </a>
          ))}
        </div>
      )}
    </Part>
  );
}
