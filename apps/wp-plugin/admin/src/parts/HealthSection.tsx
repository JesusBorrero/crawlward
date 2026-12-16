import type { HealthResponse } from "@crawlward/shared";
import { Button } from "@wordpress/components";
import { __, sprintf } from "@wordpress/i18n";
import type { ReactNode } from "react";
import { api } from "../api.js";
import type { CheckName } from "../api.js";
import { useShared } from "../app/shared.js";
import { useAction } from "../app/useAction.js";
import { ago } from "../format.js";
import { testCache } from "../logic/cacheTest.js";
import { checkText } from "../words.js";
import { ActionError } from "./ErrorView.js";
import { Part } from "./Part.js";

interface Props {
  title: string;
  anchor?: string;
  /** The state in one sentence. */
  state: ReactNode;
  /** When it was last tested; null if never, which the state then says. */
  time?: number | null;
  check?: CheckName;
  onChange: (health: HealthResponse) => void;
  children?: ReactNode;
}

/** One part of Crawlward: how it is doing, and a button to look again. */
export function HealthSection({ title, anchor, state, time, check, onChange, children }: Props) {
  const { say } = useShared();
  const { run, busy, error } = useAction();
  const start = (name: CheckName) =>
    run({
      send: () => (name === "cache" ? testCache() : api.check(name)),
      onDone: ({ outcome, health }) => {
        say(checkText(name, outcome));
        onChange(health);
      },
    });
  return (
    <Part title={title} {...(anchor && { anchor })}>
      <div className="cw-turn">
        <div>
          <p>
            <strong>{state}</strong>
          </p>
          {typeof time === "number" && (
            <p className="cw-footnote">
              {
                /* translators: %s: e.g. "2 hours ago" */
                sprintf(__("Last checked %s.", "crawlward"), ago(time))
              }
            </p>
          )}
        </div>
        {check && (
          <Button variant="secondary" disabled={busy} isBusy={busy} onClick={() => start(check)}>
            {busy ? __("Checking… up to half a minute", "crawlward") : __("Check now", "crawlward")}
          </Button>
        )}
      </div>
      <ActionError error={error} />
      {children}
    </Part>
  );
}
