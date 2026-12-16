import type { PresetName, RulesResponse } from "@crawlward/shared";
import { __, _n, sprintf } from "@wordpress/i18n";
import type { Question } from "../app/shared.js";
import { formatNumber } from "../format.js";
import { presetName } from "../words.js";

const LISTED = 5;

/** Asked before a starting point replaces rules that have exceptions. */
export const lostQuestion = (preset: PresetName, lost: string[], bots: RulesResponse["bots"]): Question => ({
  title: __("This removes your exceptions", "crawlward"),
  body: <Lost names={lost.map((id) => bots.find((bot) => bot.id === id)?.name ?? id)} />,
  /* translators: %s: Open, Balanced or Strict */
  confirmLabel: sprintf(__("Use %s", "crawlward"), presetName(preset)),
});

function Lost({ names }: { names: string[] }) {
  return (
    <>
      <p>{_n("Your exception for this bot goes:", "Your exceptions for these bots go:", names.length, "crawlward")}</p>
      <ul className="cw-list">
        {names.slice(0, LISTED).map((name) => (
          <li key={name}>{name}</li>
        ))}
      </ul>
      {names.length > LISTED && (
        <p>
          {
            /* translators: %s: number of bots */
            sprintf(__("and %s more", "crawlward"), formatNumber(names.length - LISTED))
          }
        </p>
      )}
    </>
  );
}
