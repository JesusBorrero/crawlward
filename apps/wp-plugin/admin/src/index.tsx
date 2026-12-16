import { createRoot } from "@wordpress/element";
import "./admin.scss";

const root = document.getElementById("crawlward-admin");
if (root) createRoot(root).render(<h1>Crawlward</h1>);
