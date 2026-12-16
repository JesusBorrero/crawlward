import type { CheckResponse } from "@crawlward/shared";
import { Button } from "@wordpress/components";
import { __ } from "@wordpress/i18n";
import { useAction } from "../app/useAction.js";
import type { CacheCheck, CacheState } from "../app/useCacheCheck.js";
import { repair } from "../logic/repair.js";
import { cachedAdvice, reason } from "../logic/warnings.js";
import { CHECK_RESULT, COUNTING_RESULT, EXCLUDE_YOURSELF, PLUGINS_WE_SET_UP } from "../words.js";
import { ActionError, ErrorView } from "./ErrorView.js";

interface Props {
  check: CacheCheck;
  retry: () => void;
  /** Whether we already did what we can do: the same fix is not offered twice. */
  tried: boolean;
  onFixed: (answer: CheckResponse) => void;
}

/** First step of setup: what the test found, and the repair when we can do it. */
export function SetupCheck({ check, retry, tried, onFixed }: Props) {
  const { run, busy, error } = useAction();
  const fix = () => run({ send: () => repair("cache_switch"), onDone: onFixed });
  return (
    <div className="cw-result" aria-live="polite" aria-busy={check.state === "checking" || busy}>
      <Result check={check} retry={retry} tried={tried} fix={fix} busy={busy} />
      <ActionError error={error} />
    </div>
  );
}

function Result({ check, retry, tried, fix, busy }: Omit<Props, "onFixed"> & { fix: () => void; busy: boolean }) {
  switch (check.state) {
    case "checking":
      return (
        <>
          <strong className="is-busy">{check.again ? __("Still checking…", "crawlward") : __("Checking…", "crawlward")}</strong>
          <p>{__("This can take up to half a minute. You don't have to wait: the result will also be on Health.", "crawlward")}</p>
        </>
      );
    case "slow":
      return <p>{__("The test is taking longer than usual. You can continue; the result will be on Health.", "crawlward")}</p>;
    case "failed":
      return <ErrorView error={check.error} retry={retry} />;
    case "done":
      return <Found cache={check.cache} tried={tried} fix={fix} busy={busy} />;
  }
}

function Found({ cache, tried, fix, busy }: { cache: CacheState; tried: boolean; fix: () => void; busy: boolean }) {
  const { selftest, hosts, adapters, multisite_unsupported } = cache;
  switch (selftest.result) {
    case "ok":
      return (
        <>
          <strong className="is-good">{tried ? __("Fixed. Bot visits reach us now.", "crawlward") : CHECK_RESULT.ok()}</strong>
          {hosts.includes("cloudflare") && <p>{__("This test may not have passed through Cloudflare, so its cache is not covered.", "crawlward")}</p>}
        </>
      );
    case "cached":
      break;
    default:
      return (
        <>
          <strong>{COUNTING_RESULT.error()}</strong>
          <p>{__("The numbers may still be right. You can continue.", "crawlward")}</p>
        </>
      );
  }
  const plugins = multisite_unsupported ? [] : adapters.filter((plugin) => plugin.active && plugin.supported);
  const advice = cachedAdvice(plugins, hosts);
  const repairable = advice.fix && "run" in advice.fix;
  return (
    <>
      <strong className="is-warning">{CHECK_RESULT.cached()}</strong>
      <p>{__("Your site keeps copies of its pages to be fast. When a copy answers a bot, we never see the visit.", "crawlward")}</p>
      {tried ? (
        <>
          <p>{__("That did not work yet. You can continue; Health shows what is left to do.", "crawlward")}</p>
          {plugins.map((plugin) => plugin.error && <p key={plugin.id}>{reason(plugin.error)}</p>)}
        </>
      ) : (
        <>
          <p>{advice.text}</p>
          {repairable && (
            <>
              <p>{__("You can undo this at any time on Health.", "crawlward")}</p>
              <Button variant="secondary" disabled={busy} isBusy={busy} onClick={fix}>
                {busy ? __("Working… this can take half a minute", "crawlward") : advice.fix!.label}
              </Button>
            </>
          )}
          {!repairable && hosts.length === 0 && <p>{multisite_unsupported ? EXCLUDE_YOURSELF() : PLUGINS_WE_SET_UP()}</p>}
        </>
      )}
    </>
  );
}
