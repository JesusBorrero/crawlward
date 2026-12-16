import type { AdminMeta, AdminRatioRow } from "@crawlward/shared";
import { __ } from "@wordpress/i18n";
import { Link } from "../app/route.js";
import { ratioText } from "../logic/ratio.js";

/** "Visitors sent", with what limits the number. */
export function Sent({ row, counting }: { row: AdminRatioRow | null; counting: AdminMeta["counting"] }) {
  const { visits, notes, link } = ratioText(row, counting);
  return (
    <>
      {visits}
      {notes.map((note) => (
        <small key={note}>{note}</small>
      ))}
      {link && (
        <small>
          <Link to={{ tab: link }}>{link === "settings" ? __("Settings", "crawlward") : __("See Health", "crawlward")}</Link>
        </small>
      )}
    </>
  );
}

export const visitorsNote = (): string =>
  __("Visitors are a minimum: some apps hide where a visitor comes from, and browsers without JavaScript are not counted.", "crawlward");
