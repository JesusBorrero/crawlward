/** The address is the state: every view has its own, and tabs are ordinary links. */
import { useEffect } from "react";
import type { AnchorHTMLAttributes, MouseEvent } from "react";
import type { Days } from "../api.js";
import { TABS } from "../route-types.js";
import type { Tab } from "../route-types.js";
import { useShared } from "./shared.js";

export type { Tab };
export interface Route {
  tab: Tab;
  days: Days;
  /** One bot's page, on the Bots tab. */
  bot: string | null;
  setup: boolean;
}

export function parseRoute(search: string): Route {
  const query = new URLSearchParams(search);
  const tab = TABS.find((name) => name === query.get("tab")) ?? "overview";
  return { tab, days: query.get("days") === "7" ? 7 : 30, bot: (tab === "bots" && query.get("bot")) || null, setup: query.get("view") === "setup" };
}

/** Relative to the address the browser is at, which can differ from what WordPress believes (https behind a proxy). */
export function routeUrl({ tab, days, bot, setup }: Route): string {
  const query = new URLSearchParams({ page: "crawlward" });
  if (tab !== "overview") query.set("tab", tab);
  if (days === 7) query.set("days", "7");
  if (bot) query.set("bot", bot);
  if (setup) query.set("view", "setup");
  return `${window.location.pathname}?${query}`;
}

/** `to` applied to where we are: another tab starts without the bot, and anything leaves setup. */
export function follow(from: Route, to: Partial<Route>): Route {
  return { ...from, bot: to.tab ? null : from.bot, setup: false, ...to };
}

export function useRoute(): [Route, (to: Partial<Route>) => void] {
  const { route, navigate } = useShared();
  return [route, navigate];
}

/** While `dirty`, leaving the screen or the page asks first. */
export function useLeaveGuard(dirty: boolean): void {
  const { setDirty } = useShared();
  useEffect(() => {
    if (!dirty) return undefined;
    const ask = (event: BeforeUnloadEvent) => event.preventDefault();
    setDirty(true);
    window.addEventListener("beforeunload", ask);
    return () => {
      setDirty(false);
      window.removeEventListener("beforeunload", ask);
    };
  }, [dirty, setDirty]);
}

type LinkProps = { to: Partial<Route>; onFollow?: () => void } & Omit<AnchorHTMLAttributes<HTMLAnchorElement>, "href">;

export function Link({ to, onFollow, ...props }: LinkProps) {
  const [route, navigate] = useRoute();
  const onClick = (event: MouseEvent) => {
    if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return; // New tab or window.
    event.preventDefault();
    onFollow?.();
    navigate(to);
  };
  return <a {...props} href={routeUrl(follow(route, to))} onClick={onClick} />;
}
