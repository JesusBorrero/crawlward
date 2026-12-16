import { __, _n, sprintf } from "@wordpress/i18n";
import { useCallback, useEffect, useRef, useState } from "react";
import { ApiError } from "../api.js";
import { errorText } from "../words.js";
import { useShared } from "./shared.js";
import type { MessageLink, Question } from "./shared.js";

export interface ActionOptions<T> {
  /** Sends the change; `confirm` holds the search engine bots the person agreed to block. */
  send: (confirm?: string[]) => Promise<T>;
  /** Blocking is off and this would bring back rules saved earlier: ask first. */
  dormant?: boolean;
  onDone: (result: T) => void;
  /** Message after success. */
  done?: string;
  doneLink?: MessageLink;
  /** The change no longer fits what the server has: load again. */
  onStale?: () => void;
}

const STALE = ["crawlward_suggestion_changed", "crawlward_no_suggestion", "crawlward_not_blocking"];

const oldRules = (): Question => ({
  title: __("This turns blocking on", "crawlward"),
  body: __("Blocking is off right now. This turns it on again with the rules you saved earlier, plus this one.", "crawlward"),
  confirmLabel: __("Turn blocking on", "crawlward"),
  link: { label: __("See the rules first", "crawlward"), to: { tab: "rules" } },
});

function searchEngines(bots: { name: string }[]): Question {
  const names = bots.map((bot) => bot.name).join(", ");
  return {
    title: __("Do you want to disappear from search?", "crawlward"),
    body: sprintf(
      /* translators: %s: names of search engine bots */
      _n("Blocking %s can remove your site from its search results.", "Blocking %s can remove your site from their search results.", bots.length, "crawlward"),
      names,
    ),
    confirmLabel:
      bots.length === 1
        ? /* translators: %s: name of a search engine bot */
          sprintf(__("Block %s anyway", "crawlward"), names)
        : __("Block them anyway", "crawlward"),
    danger: true,
  };
}

/** Browsers drop the focus of a button that gets disabled or goes away: give it back, or to `home`, or to the screen. */
export function keepFocus(from: Element | null, home: HTMLElement | null = null): void {
  setTimeout(() => {
    if (document.activeElement !== document.body) return;
    if (from instanceof HTMLElement && from.isConnected) from.focus();
    if (document.activeElement === document.body) home?.focus({ preventScroll: true });
    if (document.activeElement === document.body) document.querySelector<HTMLElement>(".cw-screen")?.focus({ preventScroll: true });
  });
}

/** Runs one change at a time, with the questions that belong to it. */
export function useAction() {
  const { confirm, say } = useShared();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<ApiError | null>(null);
  const running = useRef(false);
  const mounted = useRef(true);
  useEffect(() => {
    mounted.current = true;
    return () => {
      mounted.current = false;
    };
  }, []);

  const run = useCallback(
    async <T>({ send, dormant, onDone, done, doneLink, onStale }: ActionOptions<T>): Promise<void> => {
      if (running.current) return;
      running.current = true;
      const from = document.activeElement;
      setBusy(true);
      setError(null);
      try {
        if (dormant && !(await confirm(oldRules()))) return;
        let agreed: string[] | undefined;
        for (;;) {
          try {
            const result = await send(agreed);
            onDone(result);
            if (done) say(done, doneLink);
            return;
          } catch (thrown) {
            if (!(thrown instanceof ApiError) || thrown.code !== "crawlward_confirm_seo_block") throw thrown;
            const bots = thrown.data.bots as { id: string; name: string }[];
            if (!(await confirm(searchEngines(bots)))) return;
            agreed = bots.map((bot) => bot.id);
          }
        }
      } catch (thrown) {
        const failure = thrown instanceof ApiError ? thrown : new ApiError("crawlward_internal", "", 0);
        if (onStale && STALE.includes(failure.code)) {
          say(errorText(failure).text);
          onStale();
        } else if (mounted.current) setError(failure);
        else say(errorText(failure).text); // The place next to the button is gone.
      } finally {
        running.current = false;
        setBusy(false);
        keepFocus(from);
      }
    },
    [confirm, say],
  );
  return { run, busy, error };
}
