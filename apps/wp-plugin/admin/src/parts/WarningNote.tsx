import type { AdminWarning, HealthResponse } from "@crawlward/shared";
import { Button } from "@wordpress/components";
import { __ } from "@wordpress/i18n";
import type { ReactNode } from "react";
import { api } from "../api.js";
import { Link } from "../app/route.js";
import { useShared } from "../app/shared.js";
import { useAction } from "../app/useAction.js";
import { warningText } from "../logic/warnings.js";
import type { Fix } from "../logic/warnings.js";
import { ActionError } from "./ErrorView.js";

type Run = Extract<Fix, { run: string }>["run"];

async function repair(run: Run): Promise<HealthResponse> {
  if (run === "cache_switch") {
    await api.saveSettings({ cache_autoconfig: true });
    return (await api.check("cache")).health;
  }
  return (await api.check(run)).health;
}

/** One problem: what it means and what to do, with a button where we can do it ourselves. */
export function WarningNote({ warning, onFixed, children }: { warning: AdminWarning; onFixed: (health: HealthResponse) => void; children?: ReactNode }) {
  const { say } = useShared();
  const { run, busy, error } = useAction();
  const { title, text, fix } = warningText(warning);
  const start = (what: Run) =>
    run({
      send: () => repair(what),
      onDone: (health) => {
        const still = health.warnings.some(({ code }) => code === warning.code);
        say(still ? __("Checked: the problem is still there.", "crawlward") : __("Checked: this works now.", "crawlward"));
        onFixed(health);
      },
    });
  return (
    <div className="cw-warning">
      <div>
        <p>
          <strong>{title}</strong>
        </p>
        <p>{text}</p>
        {children}
      </div>
      {fix &&
        ("to" in fix ? (
          <Link to={{ tab: fix.to }} className="button">
            {fix.label}
          </Link>
        ) : (
          <Button variant="secondary" disabled={busy} isBusy={busy} onClick={() => start(fix.run)}>
            {busy ? __("Working… this can take half a minute", "crawlward") : fix.label}
          </Button>
        ))}
      <ActionError error={error} />
    </div>
  );
}
