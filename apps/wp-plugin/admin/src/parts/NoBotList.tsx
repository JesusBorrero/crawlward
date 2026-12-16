import { __ } from "@wordpress/i18n";
import { Link } from "../app/route.js";

export function NoBotList() {
  return (
    <p>
      {__("There is no usable bot list, so no bot is recognised.", "crawlward")} <Link to={{ tab: "health" }}>{__("See Health", "crawlward")}</Link>
    </p>
  );
}
