import type { AdminWarning, HealthResponse } from "@crawlward/shared";
import { Button } from "@wordpress/components";
import { __ } from "@wordpress/i18n";
import type { ReactNode } from "react";
import { Link } from "../app/route.js";
import { useShared } from "../app/shared.js";
import { useAction } from "../app/useAction.js";
import { repair } from "../logic/repair.js";
import type { Repair } from "../logic/repair.js";
import { isSeeHealth, SECTION, warningText } from "../logic/warnings.js";
import { checkText } from "../words.js";
import { ActionError } from "./ErrorView.js";

/** One problem: what it means and what to do, with a button where we can do it ourselves. */
export function WarningNote({ warning, onFixed, children }: { warning: AdminWarning; onFixed: (health: HealthResponse) => void; children?: ReactNode }) {
  const { route, say } = useShared();
  const { run, busy, error } = useAction();
  const { title, text, fix } = warningText(warning);
  const start = (what: Repair) =>
    run({
      send: () => repair(what),
      onDone: ({ outcome, health }) => {
        const still = health.warnings.some(({ code }) => code === warning.code);
        say(outcome === "busy" ? checkText("cache", outcome) : still ? __("Checked: the problem is still there.", "crawlward") : __("Checked: this works now.", "crawlward"));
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
          route.tab === fix.to ? (
            <a href={`#${SECTION[warning.code] ?? ""}`} className="button">
              {isSeeHealth(fix) ? __("See below", "crawlward") : fix.label}
            </a>
          ) : (
            <Link to={{ tab: fix.to }} className="button">
              {fix.label}
            </Link>
          )
        ) : (
          <Button variant="secondary" disabled={busy} isBusy={busy} onClick={() => start(fix.run)}>
            {busy ? __("Working… this can take half a minute", "crawlward") : fix.label}
          </Button>
        ))}
      <ActionError error={error} />
    </div>
  );
}
