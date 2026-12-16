import { __ } from "@wordpress/i18n";
import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import type { ComponentType } from "react";
import { boot } from "../boot.js";
import { Crash } from "../parts/Crash.js";
import { Header, tabName } from "../parts/Header.js";
import { ConfirmDialog } from "./ConfirmDialog.js";
import { follow, Link, parseRoute, routeUrl } from "./route.js";
import type { Route, Tab } from "./route.js";
import { SharedContext } from "./shared.js";
import type { MessageLink, Question, Shared } from "./shared.js";

export type Screens = Record<Tab | "setup", ComponentType>;

const MESSAGE_SECONDS = 10;
const siteTitle = document.title;

const unsaved = (): Question => ({
  title: __("Leave without saving?", "crawlward"),
  body: __("You have unsaved changes on this screen.", "crawlward"),
  confirmLabel: __("Leave without saving", "crawlward"),
  cancelLabel: __("Stay here", "crawlward"),
  danger: true,
});

export function App({ screens }: { screens: Screens }) {
  const [route, setRoute] = useState<Route>(() => parseRoute(window.location.search));
  const [enforcement, setEnforcement] = useState(() => boot().enforcement);
  const [setupDone, setSetupDone] = useState(() => boot().setupDone);
  const [message, setMessage] = useState<{ id: number; text: string; link?: MessageLink | undefined } | null>(null);
  const [dialog, setDialog] = useState<{ question: Question; answer: (yes: boolean) => void } | null>(null);
  const dirty = useRef(false);
  const pending = useRef<((yes: boolean) => void) | null>(null);
  const shown = useRef(route);
  shown.current = route;

  const setDirty = useCallback((value: boolean) => {
    dirty.current = value;
  }, []);
  const say = useCallback((text: string, link?: MessageLink) => setMessage((last) => ({ id: (last?.id ?? 0) + 1, text, link })), []);
  const confirm = useCallback(
    (question: Question) =>
      new Promise<boolean>((resolve) => {
        pending.current?.(false); // Only one question at a time.
        const answer = (yes: boolean) => {
          pending.current = null;
          setDialog(null);
          resolve(yes);
        };
        pending.current = answer;
        setDialog({ question, answer });
      }),
    [],
  );
  const go = useCallback((to: Route) => {
    if (routeUrl(to) !== routeUrl(shown.current)) window.history.pushState(null, "", routeUrl(to));
    setRoute(to);
  }, []);
  const navigate = useCallback(
    async (to: Partial<Route>) => {
      const leaves = routeUrl(follow(shown.current, to)) !== routeUrl(shown.current);
      if (leaves && dirty.current && !(await confirm(unsaved()))) return;
      go(follow(shown.current, to));
    },
    [confirm, go],
  );
  const finishSetup = useCallback(() => {
    setSetupDone(true);
    go(follow(shown.current, { tab: "overview" }));
  }, [go]);

  useEffect(() => {
    const onBack = async () => {
      const target = parseRoute(window.location.search);
      pending.current?.(false);
      if (!dirty.current) return setRoute(target);
      window.history.pushState(null, "", routeUrl(shown.current)); // Stay until the answer is known.
      if (await confirm(unsaved())) go(target);
    };
    window.addEventListener("popstate", onBack);
    return () => window.removeEventListener("popstate", onBack);
  }, [confirm, go]);

  useEffect(() => {
    if (!message || message.link) return undefined; // A link needs time to be reached.
    const timer = setTimeout(() => setMessage(null), MESSAGE_SECONDS * 1000);
    return () => clearTimeout(timer);
  }, [message]);

  const setup = !setupDone || route.setup;
  const view = setup ? "setup" : route.tab;
  const place = `${view} ${route.bot ?? ""}`;
  const screen = useRef<HTMLDivElement>(null);
  const first = useRef(true);
  useEffect(() => {
    document.title = `${view === "setup" ? __("Setup", "crawlward") : tabName(view)} ‹ ${siteTitle}`;
    if (first.current) {
      first.current = false;
      return;
    }
    window.scrollTo?.(0, 0);
    setMessage((last) => (last?.link ? null : last));
    if (document.activeElement === document.body) screen.current?.focus(); // The link that led here is gone.
  }, [place, view]);

  const shared = useMemo<Shared>(
    () => ({ route, navigate, setDirty, enforcement, setEnforcement, say, confirm, setupDone, finishSetup }),
    [route, navigate, setDirty, enforcement, say, confirm, setupDone, finishSetup],
  );
  const Screen = screens[view];
  return (
    <SharedContext.Provider value={shared}>
      <Header tabs={setupDone} current={setup ? null : route.tab} />
      <div className="cw-screen" ref={screen} tabIndex={-1}>
        <Crash key={place}>
          <Screen />
        </Crash>
      </div>
      <div className="cw-message" role="status">
        {message && (
          <p key={message.id}>
            {message.text} {message.link && <Link to={message.link.to}>{message.link.label}</Link>}
          </p>
        )}
      </div>
      {dialog && <ConfirmDialog key={dialog.question.title} {...dialog} />}
    </SharedContext.Provider>
  );
}
