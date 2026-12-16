import { createRoot } from "@wordpress/element";
import "./admin.scss";
import { App } from "./app/App.js";
import type { Screens } from "./app/App.js";
import { Bots } from "./screens/Bots.js";
import { Companies } from "./screens/Companies.js";
import { Overview } from "./screens/Overview.js";
import { Pages } from "./screens/Pages.js";
import { Rules } from "./screens/Rules.js";

const Soon = () => <p>…</p>;
const screens: Screens = { overview: Overview, companies: Companies, bots: Bots, pages: Pages, rules: Rules, health: Soon, settings: Soon, setup: Soon };

const root = document.getElementById("crawlward-admin");
if (root) createRoot(root).render(<App screens={screens} />);
