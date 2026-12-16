import type { RulesResponse } from "@crawlward/shared";
import { Button, ToggleControl } from "@wordpress/components";
import { __ } from "@wordpress/i18n";
import { api } from "../api.js";
import { useAction } from "../app/useAction.js";
import { boot } from "../boot.js";
import { llmsReason, LLMS_CHECK } from "../words.js";
import { ActionError } from "./ErrorView.js";
import { Part } from "./Part.js";

type Llms = RulesResponse["llms"];

/** Saved at once, apart from the rules. */
export function LlmsPart({ llms, onChange }: { llms: Llms; onChange: (llms: Llms) => void }) {
  const { run, busy, error } = useAction();
  const { enabled, mode, check, preview } = llms;
  const test = async () => (await api.check("llms")).health.llms;
  const change = (send: () => Promise<Omit<Llms, "preview">>) => run({ send, onDone: (now) => onChange({ ...now, preview }) });
  const turn = (on: boolean) =>
    change(async () => {
      await api.saveSettings({ llms_txt: on });
      return on ? test() : { ...llms, enabled: false };
    });
  const reason = llmsReason(llms);
  const setting = mode === "discouraged" ? { url: boot().readingUrl, label: __("Reading settings", "crawlward") } : mode === "plain_permalinks" ? { url: boot().permalinkUrl, label: __("Permalink settings", "crawlward") } : null;
  return (
    <Part title={__("llms.txt", "crawlward")}>
      <p>{__("A short guide to your site, written for AI. Few AI companies read it today, so don't expect much from it.", "crawlward")}</p>
      <ToggleControl label={__("Offer an llms.txt. This switch is saved at once.", "crawlward")} checked={enabled} disabled={busy} onChange={turn} __nextHasNoMarginBottom />
      {enabled && (
        <p>
          {reason ?? (check ? LLMS_CHECK[check.result]() : __("Not tested yet.", "crawlward"))} {setting && <a href={setting.url}>{setting.label}</a>}{" "}
          {mode === "virtual" && (
            <Button variant="link" disabled={busy} onClick={() => change(test)}>
              {busy ? __("Testing…", "crawlward") : __("Test again", "crawlward")}
            </Button>
          )}
        </p>
      )}
      <ActionError error={error} />
      {preview === null ? (
        <p>{__("The preview could not be read.", "crawlward")}</p>
      ) : (
        <details>
          <summary>{__("Preview", "crawlward")}</summary>
          <pre className="cw-text" tabIndex={0}>
            {preview}
          </pre>
        </details>
      )}
    </Part>
  );
}
