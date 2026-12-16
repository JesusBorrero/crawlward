import type { EmailResponse } from "@crawlward/shared";
import { Button } from "@wordpress/components";
import { __, sprintf } from "@wordpress/i18n";
import { useState } from "react";
import { api } from "../api.js";
import { useShared } from "../app/shared.js";
import { useAction } from "../app/useAction.js";
import { Loaded, useLoad } from "../app/useLoad.js";
import { boot } from "../boot.js";
import { formatTime } from "../format.js";
import { reason } from "../logic/warnings.js";
import { ActionError } from "./ErrorView.js";

/** Below the weekly email's switch: where it goes, what happened last, and a test. `on` is the switch. */
export function EmailPart({ on }: { on: boolean }) {
  const load = useLoad(`email:${on}`, api.email);
  return (
    <div className="cw-email">
      <Loaded load={load}>{(email) => <Body email={email} onTest={(last) => load.change((now) => ({ ...now, last }))} />}</Loaded>
    </div>
  );
}

function Body({ email: { to, last, next }, onTest }: { email: EmailResponse; onTest: (last: EmailResponse["last"]) => void }) {
  const { run, busy, error } = useAction();
  const { say } = useShared();
  const [refused, setRefused] = useState(false);
  const send = () => {
    setRefused(false);
    return run({
      send: api.testEmail,
      // Only the result: the switch may have changed since this request began, so its `next` may be old.
      onDone: ({ ok, last: result }) => {
        setRefused(!ok);
        onTest(result);
        if (ok) say(__("Test email handed over to your site's mail system.", "crawlward"));
      },
    });
  };
  return (
    <>
      <p>
        {
          /* translators: %s: email address */
          sprintf(__("Goes to %s.", "crawlward"), to)
        }{" "}
        <a href={boot().generalUrl}>{__("Change the address", "crawlward")}</a>
      </p>
      {last && (
        <p role={refused ? "alert" : undefined}>
          {last.ok
            ? /* translators: %s: date and time */
              sprintf(__("Last email: %s", "crawlward"), formatTime(last.time))
            : [
                /* translators: %s: date and time */
                sprintf(__("The last email could not be sent (%s).", "crawlward"), formatTime(last.time)),
                reason(last.error) || __("WordPress gave no reason.", "crawlward"),
              ].join(" ")}
        </p>
      )}
      {next !== null && (
        <p>
          {
            /* translators: %s: date and time */
            sprintf(__("Next email: %s", "crawlward"), formatTime(next))
          }
        </p>
      )}
      <Button variant="secondary" disabled={busy} isBusy={busy} onClick={send}>
        {__("Send a test email", "crawlward")}
      </Button>
      <ActionError error={error} />
      <p className="cw-hint">
        {__("WordPress can only tell that it handed the email over. Nothing there? Look in the spam folder, or ask your host about email.", "crawlward")}
      </p>
    </>
  );
}
