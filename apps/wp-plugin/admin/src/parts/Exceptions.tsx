import type { RulesResponse } from "@crawlward/shared";
import { Button, ComboboxControl } from "@wordpress/components";
import { __, sprintf } from "@wordpress/i18n";
import { useRef } from "react";
import { Link } from "../app/route.js";
import { keepFocus } from "../app/useAction.js";
import type { Draft } from "../logic/draft.js";
import { purposeName } from "../words.js";
import { Choice } from "./Choice.js";
import { Part } from "./Part.js";

interface Props {
  bots: RulesResponse["bots"];
  draft: Draft;
  onChange: (overrides: Draft["overrides"]) => void;
}

export function Exceptions({ bots, draft: { overrides, categories }, onChange }: Props) {
  const ids = Object.keys(overrides);
  const find = (id: string) => bots.find((bot) => bot.id === id);
  const add = (id: string | null | undefined) => {
    const bot = id && find(id);
    // An exception says the opposite of the rule, else it would not be one.
    if (bot) onChange({ ...overrides, [bot.id]: categories[bot.category] === "block" ? "allow" : "block" });
  };
  const home = useRef<HTMLDivElement>(null);
  const remove = (id: string) => {
    onChange(Object.fromEntries(Object.entries(overrides).filter(([other]) => other !== id)));
    keepFocus(null, home.current);
  };
  return (
    <Part title={__("Exceptions for single bots", "crawlward")}>
      <div ref={home} tabIndex={-1}>
        <p>{__("A bot listed here follows its own setting, whatever the rule for its purpose says.", "crawlward")}</p>
        {ids.length > 0 && (
          <ul className="cw-rows">
            {ids.map((id) => {
              const bot = find(id);
              const name = bot?.name ?? id;
              /* translators: %s: bot */
              const label = sprintf(__("Remove the exception for %s", "crawlward"), name);
              return (
                <li key={id}>
                  <div>
                    <strong>{name}</strong>
                    <small>
                      {bot
                        ? /* translators: 1: company, 2: purpose such as "AI training" */
                          sprintf(__("%1$s, %2$s", "crawlward"), bot.operator_name, purposeName(bot.category))
                        : __("No longer on the bot list", "crawlward")}
                    </small>
                  </div>
                  <Choice name={name} blocked={overrides[id] === "block"} onChange={(action) => onChange({ ...overrides, [id]: action })} />
                  <Button variant="link" isDestructive aria-label={label} onClick={() => remove(id)}>
                    {__("Remove", "crawlward")}
                  </Button>
                </li>
              );
            })}
          </ul>
        )}
        {bots.length === 0 ? (
          <p>
            {__("There is no usable bot list, so no exception can be added.", "crawlward")} <Link to={{ tab: "health" }}>{__("See Health", "crawlward")}</Link>
          </p>
        ) : (
          <div className="cw-add">
            <ComboboxControl
              label={__("Add an exception", "crawlward")}
              help={__("Type the name of a bot or a company.", "crawlward")}
              value={null}
              onChange={add}
              options={bots.filter((bot) => !ids.includes(bot.id)).map((bot) => ({ value: bot.id, label: `${bot.name} (${bot.operator_name})` }))}
              __nextHasNoMarginBottom
            />
          </div>
        )}
      </div>
    </Part>
  );
}
