import { createRoot } from "@wordpress/element";
import "./admin.scss";
import { App } from "./app/App.js";
import type { Screens } from "./app/App.js";

const Soon = () => <p>…</p>;
const screens: Screens = { overview: Soon, companies: Soon, bots: Soon, pages: Soon, rules: Soon, health: Soon, settings: Soon, setup: Soon };

const root = document.getElementById("crawlward-admin");
if (root) createRoot(root).render(<App screens={screens} />);
