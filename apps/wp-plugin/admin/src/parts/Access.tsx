import type { AdminEnforcement, AdminRule, Category, RulesResponse } from "@crawlward/shared";
import { Button } from "@wordpress/components";
import { __, sprintf } from "@wordpress/i18n";
import { api } from "../api.js";
import { useShared } from "../app/shared.js";
import { useAction } from "../app/useAction.js";
import { purposeName } from "../words.js";
import { ActionError } from "./ErrorView.js";

interface Props {
  bot: { id: string; name: string; category: Category; robots_only: boolean; in_registry: boolean; rule: AdminRule };
  enforcement: AdminEnforcement;
  onChange: (rules: RulesResponse) => void;
}

/** Allow or block one bot. While nothing is blocked there is nothing to allow, so only Block is offered. */
export function Access({ bot, enforcement, onChange }: Props) {
  const { setEnforcement } = useShared();
  const { run, busy, error } = useAction();
  const { id, name, rule } = bot;
  if (!bot.in_registry) return <small>{__("No longer on the bot list, so there is no rule for it.", "crawlward")}</small>;

  const change = (action: "allow" | "block" | null, done: string) =>
    run({
      send: (confirm) => api.botRule(id, { action, ...(confirm && { confirm_seo_block: confirm }) }),
      dormant: enforcement.dormant_rules && action === "block",
      done,
      onDone: (rules) => {
        setEnforcement(rules.enforcement);
        onChange(rules);
      },
    });
  const blocked = rule.action === "block";
  const block = () =>
    change(
      "block",
      enforcement.on
        ? /* translators: %s: bot */
          sprintf(__("%s is blocked.", "crawlward"), name)
        : /* translators: %s: bot */
          sprintf(__("%s is blocked. Blocking is now on.", "crawlward"), name),
    );
  /* translators: %s: bot */
  const allow = () => change("allow", sprintf(__("%s is allowed.", "crawlward"), name));
  /* translators: %s: bot */
  const followRule = () => change(null, sprintf(__("%s follows the rule again.", "crawlward"), name));
  /* translators: %s: bot */
  const allowLabel = sprintf(__("Allow %s", "crawlward"), name);
  /* translators: %s: bot */
  const blockLabel = sprintf(__("Block %s", "crawlward"), name);
  /* translators: %s: bot */
  const ruleLabel = sprintf(__("Use the rule for %s", "crawlward"), name);
  /* translators: %s: purpose, such as "AI training" */
  const byRule = sprintf(__("by your %s rule", "crawlward"), purposeName(bot.category));

  return (
    <div className="cw-access">
      {enforcement.on ? (
        <div className="cw-switch" role="group" aria-label={name}>
          <button type="button" aria-label={allowLabel} aria-pressed={!blocked} disabled={busy} onClick={() => blocked && allow()}>
            {__("Allow", "crawlward")}
          </button>
          <button type="button" aria-label={blockLabel} aria-pressed={blocked} disabled={busy} onClick={() => !blocked && block()}>
            {__("Block", "crawlward")}
          </button>
        </div>
      ) : (
        <Button variant="secondary" size="small" aria-label={blockLabel} disabled={busy} isBusy={busy} onClick={block}>
          {__("Block", "crawlward")}
        </Button>
      )}
      {enforcement.on && rule.override !== null && (
        <Button variant="link" aria-label={ruleLabel} disabled={busy} onClick={followRule}>
          {__("Use the rule", "crawlward")}
        </Button>
      )}
      {enforcement.on && rule.override === null && <small>{rule.reason === "seo_rail" ? __("kept allowed, because it is a search engine", "crawlward") : byRule}</small>}
      {bot.robots_only && <small>{__("Never visits under this name. Blocking adds a line to robots.txt.", "crawlward")}</small>}
      <ActionError error={error} />
    </div>
  );
}
