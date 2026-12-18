import type { UsagePingResponse } from "@crawlward/shared";
import { Button } from "@wordpress/components";
import { __, sprintf } from "@wordpress/i18n";
import { useState } from "react";
import { api } from "../api.js";
import { Loaded, useLoad } from "../app/useLoad.js";
import { formatTime } from "../format.js";
import { reason } from "../logic/warnings.js";

/** Below the usage ping's switch: the exact report, and what happened last. `on` is the switch. */
export function PingPart({ on }: { on: boolean }) {
  const load = useLoad(`usage-ping:${on}`, api.usagePing);
  return (
    <div className="cw-ping">
      <Loaded load={load}>{(ping) => <Body ping={ping} />}</Loaded>
    </div>
  );
}

function Body({ ping: { on, payload, example, error, last } }: { ping: UsagePingResponse }) {
  const [shown, setShown] = useState(false);
  return (
    <>
      {on && <p>{error === "id_not_stored" ? __("Could not save the site's number, so no report is sent. We try again every day.", "crawlward") : lastLine(last)}</p>}
      <Button variant="link" aria-expanded={shown} onClick={() => setShown(!shown)}>
        {shown ? __("Hide what is sent", "crawlward") : __("See what is sent", "crawlward")}
      </Button>
      {shown &&
        (payload === null ? (
          <p>{__("The numbers can't be read right now, so nothing would be sent.", "crawlward")}</p>
        ) : (
          <>
            {example && !on && <p>{__("The number is an example; a new one is made when you switch this on.", "crawlward")}</p>}
            <pre tabIndex={0}>{JSON.stringify(payload, null, 2)}</pre>
          </>
        ))}
    </>
  );
}

function lastLine(last: UsagePingResponse["last"]): string {
  if (last === null) return __("Not sent yet.", "crawlward");
  if (last.ok) {
    /* translators: %s: date and time */
    return sprintf(__("Last sent: %s", "crawlward"), formatTime(last.time));
  }
  return [
    /* translators: %s: date and time */
    sprintf(__("The last report could not be sent (%s).", "crawlward"), formatTime(last.time)),
    reason(last.error),
  ]
    .filter((s) => s !== "")
    .join(" ");
}
