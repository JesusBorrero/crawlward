import { createRoot } from "@wordpress/element";
import "./admin.scss";
import { App } from "./app/App.js";
import type { Screens } from "./app/App.js";
import { Bots } from "./screens/Bots.js";
import { Companies } from "./screens/Companies.js";
import { Health } from "./screens/Health.js";
import { Overview } from "./screens/Overview.js";
import { Pages } from "./screens/Pages.js";
import { Rules } from "./screens/Rules.js";
import { Settings } from "./screens/Settings.js";
import { SetupWizard } from "./screens/SetupWizard.js";

const screens: Screens = { overview: Overview, companies: Companies, bots: Bots, pages: Pages, rules: Rules, health: Health, settings: Settings, setup: SetupWizard };

const root = document.getElementById("crawlward-admin");
if (root) createRoot(root).render(<App screens={screens} />);
