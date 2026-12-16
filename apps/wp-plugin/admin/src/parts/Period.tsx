import { __, sprintf } from "@wordpress/i18n";
import { Link, useRoute } from "../app/route.js";
import { formatNumber } from "../format.js";

/** The 7 / 30 days switch. */
export function Period() {
  const [{ days: current }] = useRoute();
  return (
    <div className="cw-period" role="group" aria-label={__("Period", "crawlward")}>
      {([7, 30] as const).map((days) => (
        <Link key={days} to={{ days }} aria-current={days === current ? "true" : undefined}>
          {
            /* translators: %s: 7 or 30 */
            sprintf(__("%s days", "crawlward"), formatNumber(days))
          }
        </Link>
      ))}
    </div>
  );
}
