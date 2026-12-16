import type { PresetName, RulesResponse } from "@crawlward/shared";
import { Button, ToggleControl } from "@wordpress/components";
import { __, _n, sprintf } from "@wordpress/i18n";
import { useEffect, useState } from "react";
import { api } from "../api.js";
import { Link, useLeaveGuard } from "../app/route.js";
import { useShared } from "../app/shared.js";
import { useAction } from "../app/useAction.js";
import { Loaded, useLoad } from "../app/useLoad.js";
import { formatList, formatNumber } from "../format.js";
import { blocksNothing, knownFirst, lostExceptions, presetState, sameDraft, toDraft, toRequest, withPreset } from "../logic/draft.js";
import type { Draft } from "../logic/draft.js";
import { Choice } from "../parts/Choice.js";
import { ActionError } from "../parts/ErrorView.js";
import { Exceptions } from "../parts/Exceptions.js";
import { LlmsPart } from "../parts/LlmsPart.js";
import { Part } from "../parts/Part.js";
import { RobotsPart } from "../parts/RobotsPart.js";
import { presetName, presetText, PURPOSES, purposeName, purposeText } from "../words.js";

const PRESETS: PresetName[] = ["open", "balanced", "strict"];
const LISTED = 5;
const NAMED = 3;

export function Rules() {
  const load = useLoad("rules", api.rules);
  const [draft, setDraft] = useState<Draft | null>(null); // Null: as saved.
  const { setEnforcement } = useShared();
  const enforcement = load.data?.enforcement;
  useEffect(() => {
    if (enforcement) setEnforcement(enforcement);
  }, [enforcement, setEnforcement]);
  return <Loaded load={load}>{(rules) => <Form rules={rules} draft={draft} setDraft={setDraft} setRules={load.set} />}</Loaded>;
}

interface FormProps {
  rules: RulesResponse;
  draft: Draft | null;
  setDraft: (draft: Draft | null) => void;
  setRules: (rules: RulesResponse) => void;
}

function Form({ rules, draft: changed, setDraft, setRules }: FormProps) {
  const { confirm } = useShared();
  const saving = useAction();
  const saved = toDraft(rules);
  const draft = changed ?? saved;
  const dirty = !sameDraft(saved, draft);
  useLeaveGuard(dirty);
  const { bots, presets, enforcement, policy_invalid } = rules;

  const start = async (name: PresetName) => {
    const lost = lostExceptions(draft);
    const ask = {
      title: __("This removes your exceptions", "crawlward"),
      body: <Lost names={lost.map((id) => bots.find((bot) => bot.id === id)?.name ?? id)} />,
      /* translators: %s: Open, Balanced or Strict */
      confirmLabel: sprintf(__("Use %s", "crawlward"), presetName(name)),
    };
    if (lost.length === 0 || (await confirm(ask))) setDraft(withPreset(name, presets));
  };
  const save = (enforce: boolean) =>
    saving.run({
      send: (agreed) => api.saveRules({ ...toRequest(draft, enforce), ...(agreed && { confirm_seo_block: agreed }) }),
      done: enforce && !enforcement.on ? __("Your rules are saved and blocking is on.", "crawlward") : __("Your rules are saved.", "crawlward"),
      onDone: (now) => {
        setRules(now);
        setDraft(null);
      },
    });

  return (
    <>
      {policy_invalid && (
        <div className="cw-error" role="note">
          <p>{__("Your saved rules are damaged, so nothing is blocked. Choose a starting point below and save it.", "crawlward")}</p>
        </div>
      )}
      <State rules={rules} waiting={dirty} nothing={blocksNothing(saved)} onChange={setRules} />
      <fieldset className="cw-form" disabled={saving.busy}>
        <legend className="screen-reader-text">{__("Your rules", "crawlward")}</legend>
        <Part title={__("Start from", "crawlward")}>
          <p>{__("A starting point fills in everything below. You can change each part afterwards.", "crawlward")}</p>
          <div className="cw-presets">
            {PRESETS.map((name) => (
              <button key={name} type="button" aria-pressed={draft.preset === name && presetState(draft, presets) === "same" && !policy_invalid} onClick={() => start(name)}>
                <strong>{presetName(name)}</strong>
                <span>{presetText(name)}</span>
              </button>
            ))}
          </div>
          {presetState(draft, presets) === "changed" && (
            <p className="cw-changed">
              {
                /* translators: %s: Open, Balanced or Strict */
                sprintf(__("%s, changed by you", "crawlward"), presetName(draft.preset))
              }
            </p>
          )}
        </Part>
        <Part title={__("Rules by purpose", "crawlward")}>
          <ul className="cw-rows">
            {PURPOSES.map((purpose) => (
              <li key={purpose}>
                <div>
                  <strong>{purposeName(purpose)}</strong>
                  <span>{purposeText(purpose)}</span>
                  <small>{some(bots.filter((bot) => bot.category === purpose))}</small>
                </div>
                <Choice
                  name={purposeName(purpose)}
                  blocked={draft.categories[purpose] === "block"}
                  onChange={(action) => setDraft({ ...draft, categories: { ...draft.categories, [purpose]: action } })}
                />
              </li>
            ))}
          </ul>
        </Part>
        <Part title={__("Fake bots", "crawlward")}>
          <ToggleControl
            label={__("Block visitors who pretend to be a known bot", "crawlward")}
            checked={draft.block_spoofed}
            onChange={(block_spoofed) => setDraft({ ...draft, block_spoofed })}
            __nextHasNoMarginBottom
          />
          <p>
            {__("For each company this starts only after one of its real bots has visited, so that we never block a real one by mistake.", "crawlward")}{" "}
            <Link to={{ tab: "health" }}>{__("See Health", "crawlward")}</Link>
          </p>
        </Part>
        <Exceptions bots={bots} draft={draft} onChange={(overrides) => setDraft({ ...draft, overrides })} />
      </fieldset>
      <RobotsPart robots={rules.robots} on={enforcement.on} dirty={dirty} />
      <LlmsPart llms={rules.llms} onChange={(llms) => setRules({ ...rules, llms })} />
      {(dirty || policy_invalid) && (
        <div className="cw-savebar" role="region" aria-label={__("Save your rules", "crawlward")}>
          <strong>{dirty ? __("You have unsaved changes", "crawlward") : __("Save to replace the damaged rules", "crawlward")}</strong>
          <div className="cw-buttons">
            {dirty && (
              <Button variant="tertiary" disabled={saving.busy} onClick={() => setDraft(null)}>
                {__("Discard", "crawlward")}
              </Button>
            )}
            {!enforcement.on && (
              <Button variant="secondary" disabled={saving.busy} onClick={() => save(false)}>
                {__("Save without blocking", "crawlward")}
              </Button>
            )}
            <Button variant="primary" disabled={saving.busy} isBusy={saving.busy} onClick={() => save(true)}>
              {enforcement.on ? __("Save rules", "crawlward") : __("Save and start blocking", "crawlward")}
            </Button>
          </div>
          <ActionError error={saving.error} />
        </div>
      )}
    </>
  );
}

/** "GPTBot, ClaudeBot, CCBot and 25 more" */
function some(bots: RulesResponse["bots"]): string {
  const { shown, more } = knownFirst(bots, NAMED);
  const names = shown.map((bot) => bot.name);
  if (more === 0) return formatList(names);
  /* translators: 1: names of bots, 2: number of other bots */
  return sprintf(__("%1$s and %2$s more", "crawlward"), names.join(", "), formatNumber(more));
}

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

/** Whether blocking is on; changed at once, the rules stay. */
function State({ rules, waiting, nothing, onChange }: { rules: RulesResponse; waiting: boolean; nothing: boolean; onChange: (rules: RulesResponse) => void }) {
  const { run, busy, error } = useAction();
  const { on } = rules.enforcement;
  const turn = (next: boolean) =>
    run({
      send: (agreed) => api.enforcement({ on: next, ...(agreed && { confirm_seo_block: agreed }) }),
      done: next ? __("Blocking is on.", "crawlward") : __("Blocking is paused. Your rules are kept.", "crawlward"),
      onDone: onChange,
    });
  return (
    <Part title={on ? __("Blocking is on", "crawlward") : __("Nothing is blocked", "crawlward")}>
      <div className="cw-turn">
        <p>
          {on
            ? __("Bots are allowed or blocked by the rules below.", "crawlward")
            : __("Crawlward only watches. Start blocking to use your saved rules.", "crawlward")}{" "}
          {nothing && !rules.policy_invalid && __("Your saved rules allow every bot.", "crawlward")}{" "}
          {!on && waiting && __("Save your changes first.", "crawlward")}
        </p>
        {on ? (
          <Button variant="secondary" disabled={busy} isBusy={busy} onClick={() => turn(false)}>
            {__("Pause blocking", "crawlward")}
          </Button>
        ) : (
          <Button variant={waiting || rules.policy_invalid ? "secondary" : "primary"} disabled={busy || waiting || rules.policy_invalid} isBusy={busy} onClick={() => turn(true)}>
            {__("Start blocking", "crawlward")}
          </Button>
        )}
      </div>
      <ActionError error={error} />
    </Part>
  );
}
