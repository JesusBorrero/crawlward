import type { AdminEnforcement, AdminSuggestion, SuggestionsResponse } from "@crawlward/shared";
import { Button } from "@wordpress/components";
import { __, _n, sprintf } from "@wordpress/i18n";
import { api } from "../api.js";
import { useShared } from "../app/shared.js";
import { useAction } from "../app/useAction.js";
import { formatList } from "../format.js";
import { ActionError } from "./ErrorView.js";

interface Props {
  suggestion: AdminSuggestion;
  enforcement: AdminEnforcement;
  /** The card on the Overview: the main button, "Not now", and the full explanation. */
  card?: boolean;
  onDone: (answer: SuggestionsResponse) => void;
  onStale: () => void;
}

const names = (bots: { name: string }[]): string => formatList(bots.map((bot) => bot.name));

export function SuggestionActions({ suggestion, enforcement, card = false, onDone, onStale }: Props) {
  const { setEnforcement } = useShared();
  const { run, busy, error } = useAction();
  const { operator_id, name, block, keep } = suggestion;
  const finish = (answer: SuggestionsResponse) => {
    setEnforcement(answer.enforcement);
    onDone(answer);
  };
  const accept = () =>
    run({
      send: (confirm) => api.accept(operator_id, { block: block.map((bot) => bot.id), ...(confirm && { confirm_seo_block: confirm }) }),
      dormant: enforcement.dormant_rules,
      /* translators: %s: company */
      done: sprintf(__("%s training is blocked.", "crawlward"), name),
      doneLink: { label: __("See your rules", "crawlward"), to: { tab: "rules" } },
      onDone: finish,
      onStale,
    });
  const dismiss = () => run({ send: () => api.dismiss(operator_id), done: __("Hidden for 90 days.", "crawlward"), onDone: finish, onStale });
  /* translators: %s: company */
  const label = sprintf(__("Block %s training", "crawlward"), name);
  /* translators: %s: names of bots */
  const blocks = sprintf(__("Blocks %s.", "crawlward"), names(block));

  if (!card) {
    // Starts with the words on the button, so that voice control finds it.
    /* translators: %s: company */
    const full = sprintf(__("Block training: %s", "crawlward"), name);
    return (
      <div className="cw-suggestion">
        <Button variant="secondary" size="small" aria-label={full} disabled={busy} isBusy={busy} onClick={accept}>
          {__("Block training", "crawlward")}
        </Button>
        <small>{blocks}</small>
        <ActionError error={error} />
      </div>
    );
  }
  const keeps =
    keep.length > 0 &&
    sprintf(
      /* translators: 1: names of bots, 2: company */
      _n("%1$s stays allowed, so %2$s can still cite you.", "%1$s stay allowed, so %2$s can still cite you.", keep.length, "crawlward"),
      names(keep),
      name,
    );
  const only = !enforcement.on && !enforcement.dormant_rules && __("Nothing else will be blocked.", "crawlward");
  return (
    <div className="cw-suggestion is-card">
      <div className="cw-buttons">
        <Button variant="primary" disabled={busy} isBusy={busy} onClick={accept}>
          {label}
        </Button>
        <Button variant="tertiary" disabled={busy} onClick={dismiss}>
          {__("Not now", "crawlward")}
        </Button>
      </div>
      <p>{[blocks, keeps, only].filter(Boolean).join(" ")}</p>
      <ActionError error={error} />
    </div>
  );
}
