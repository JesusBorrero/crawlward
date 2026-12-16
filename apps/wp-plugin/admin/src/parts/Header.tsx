import { __ } from "@wordpress/i18n";
import { Link } from "../app/route.js";
import { useShared } from "../app/shared.js";
import { TABS } from "../route-types.js";
import type { Tab } from "../route-types.js";

const NAME: Record<Tab, () => string> = {
  overview: () => __("Overview", "crawlward"),
  companies: () => __("Companies", "crawlward"),
  bots: () => __("Bots", "crawlward"),
  pages: () => __("Pages", "crawlward"),
  rules: () => __("Rules", "crawlward"),
  health: () => __("Health", "crawlward"),
  settings: () => __("Settings", "crawlward"),
};
export const tabName = (tab: Tab): string => NAME[tab]();

export function Header({ tabs, current }: { tabs: boolean; current: Tab | null }) {
  const { on } = useShared().enforcement;
  return (
    <header className="cw-header">
      <div className="cw-title">
        <h1>Crawlward</h1>
        {tabs && (
          <p className={on ? "cw-state is-on" : "cw-state"}>
            <span>{on ? __("Blocking is on", "crawlward") : __("Only watching, nothing is blocked", "crawlward")}</span>
            {current !== "rules" && <Link to={{ tab: "rules" }}>{__("Change", "crawlward")}</Link>}
          </p>
        )}
      </div>
      {tabs && (
        <nav className="nav-tab-wrapper cw-tabs" aria-label={__("Crawlward screens", "crawlward")}>
          {TABS.map((tab) => (
            <Link key={tab} to={{ tab }} className={tab === current ? "nav-tab nav-tab-active" : "nav-tab"} aria-current={tab === current ? "page" : undefined}>
              {tabName(tab)}
            </Link>
          ))}
        </nav>
      )}
    </header>
  );
}
