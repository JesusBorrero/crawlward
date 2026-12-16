import type { CheckResponse, OnboardingResponse, PresetName, RulesResponse } from "@crawlward/shared";
import { Button, ToggleControl } from "@wordpress/components";
import { __, sprintf } from "@wordpress/i18n";
import { useEffect, useId, useRef, useState } from "react";
import type { ReactNode } from "react";
import { api } from "../api.js";
import { useShared } from "../app/shared.js";
import { useAction } from "../app/useAction.js";
import { useCacheCheck } from "../app/useCacheCheck.js";
import { Loaded, useLoad } from "../app/useLoad.js";
import { formatNumber } from "../format.js";
import { lostExceptions, toDraft } from "../logic/draft.js";
import { ActionError } from "../parts/ErrorView.js";
import { lostQuestion } from "../parts/lostQuestion.js";
import { SetupCheck } from "../parts/SetupCheck.js";
import { presetName, presetText, SWITCHES } from "../words.js";

type Step = 1 | 2 | 3;
type Access = PresetName | "keep" | "watch";
const EXTRAS = SWITCHES.filter(({ id }) => id !== "referral_tracking") as ((typeof SWITCHES)[number] & { id: Extra })[];
type Extra = "email_enabled" | "registry_sync" | "usage_ping";

interface Start {
  onboarding: OnboardingResponse;
  /** The rules so far; null on a new site, where there is nothing to keep. */
  rules: RulesResponse | null;
}

async function load(again: boolean): Promise<Start> {
  const onboarding = await api.onboarding();
  const { on, dormant_rules } = onboarding.enforcement;
  return { onboarding, rules: again || on || dormant_rules ? await api.rules() : null };
}

export function SetupWizard() {
  const { setupDone, finishSetup, say } = useShared();
  const [again] = useState(setupDone);
  const start = useLoad("setup", () => load(again));
  const leaving = useAction();
  // Where the site can't save anything, setup must not be the only screen there is.
  const skip = () =>
    again
      ? finishSetup()
      : leaving.run({
          send: () => api.completeSetup().then(() => true, () => false),
          onDone: (kept) => {
            finishSetup();
            if (!kept) say(__("Your site did not save that you skipped setup, so it may open again.", "crawlward"));
          },
        });
  return (
    <div className="cw-setup">
      <Loaded load={start}>{(data) => <Steps {...data} again={again} />}</Loaded>
      <div className="cw-skip">
        <Button variant="link" disabled={leaving.busy} onClick={skip}>
          {again ? __("Close setup", "crawlward") : __("Skip setup", "crawlward")}
        </Button>
      </div>
    </div>
  );
}

function Steps({ onboarding, rules: before, again }: Start & { again: boolean }) {
  const { setEnforcement, confirm, finishSetup } = useShared();
  const cache = useCacheCheck();
  const [tried, setTried] = useState(false);
  const fixed = (answer: CheckResponse) => {
    if (answer.outcome !== "busy") setTried(true);
    cache.set(answer);
  };
  const { run, busy, error } = useAction();
  const [step, show] = useState<Step>(1);
  const [moved, setMoved] = useState(false);
  const setStep = (to: Step) => {
    setMoved(true);
    show(to);
  };
  const [rules, setRules] = useState(before);
  const on = rules ? rules.enforcement.on : onboarding.enforcement.on;
  const canKeep = before !== null && !before.policy_invalid;
  const [access, setAccess] = useState<Access>(canKeep ? "keep" : "balanced");
  const [extras, setExtras] = useState<Record<Extra, boolean>>(() => {
    const { email_enabled, registry_sync, usage_ping } = onboarding.settings;
    return { email_enabled, registry_sync, usage_ping };
  });

  const saved = (now: RulesResponse) => {
    setRules(now);
    setEnforcement(now.enforcement);
    setStep(3);
  };
  const applyAccess = async () => {
    if (access === "keep" || (access === "watch" && !on)) return setStep(3);
    if (access === "watch") return run({ send: () => api.enforcement({ on: false }), onDone: saved });
    const lost = rules && !rules.policy_invalid ? lostExceptions(toDraft(rules)) : [];
    if (rules && lost.length > 0 && !(await confirm(lostQuestion(access, lost, rules.bots)))) return;
    await run({ send: (agreed) => api.preset({ preset: access, ...(agreed && { confirm_seo_block: agreed }) }), onDone: saved });
  };
  const finish = () =>
    run({
      send: async () => {
        await api.saveSettings(extras);
        await api.completeSetup();
      },
      done: again ? __("Your choices are saved.", "crawlward") : __("You're set. Bots show up here as they visit, usually within a day.", "crawlward"),
      onDone: finishSetup,
    });

  const back = (to: Step) => (
    <Button variant="tertiary" disabled={busy} onClick={() => setStep(to)}>
      {__("Back", "crawlward")}
    </Button>
  );
  switch (step) {
    case 1:
      return (
        <StepCard key={1} step={1} moved={moved} title={__("Can we see every bot visit?", "crawlward")}>
          <p>{__("We visit a few of your pages the way an AI bot would, to find out whether such visits reach us.", "crawlward")}</p>
          <SetupCheck check={cache.check} retry={cache.start} tried={tried} onFixed={fixed} />
          <div className="cw-buttons">
            <Button variant="primary" onClick={() => setStep(2)}>
              {__("Continue", "crawlward")}
            </Button>
          </div>
        </StepCard>
      );
    case 2:
      return (
        <StepCard key={2} step={2} moved={moved} title={__("Who may read your site?", "crawlward")}>
          <p>{__("You can change this at any time on the Rules tab, also for single bots.", "crawlward")}</p>
          <AccessChoice access={access} canKeep={canKeep} canWatch={!canKeep || on} on={on} disabled={busy} onChange={setAccess} />
          <div className="cw-buttons">
            <Button variant="primary" disabled={busy} isBusy={busy} onClick={applyAccess}>
              {access === "keep"
                ? __("Continue", "crawlward")
                : access === "watch"
                  ? __("Continue without blocking", "crawlward")
                  : /* translators: %s: Open, Balanced or Strict */
                    sprintf(__("Apply %s", "crawlward"), presetName(access))}
            </Button>
            {back(1)}
          </div>
          <ActionError error={error} />
        </StepCard>
      );
    case 3:
      return (
        <StepCard key={3} step={3} moved={moved} title={__("A few extras", "crawlward")}>
          <p>{__("All of these can be changed later in Settings.", "crawlward")}</p>
          {EXTRAS.map(({ id, label, help }) => (
            <div key={id} className="cw-setting">
              <ToggleControl label={label()} help={help()} checked={extras[id]} disabled={busy} onChange={(value) => setExtras({ ...extras, [id]: value })} __nextHasNoMarginBottom />
            </div>
          ))}
          <div className="cw-buttons">
            <Button variant="primary" disabled={busy} isBusy={busy} onClick={finish}>
              {__("Finish", "crawlward")}
            </Button>
            {back(2)}
          </div>
          <ActionError error={error} />
        </StepCard>
      );
  }
}

/** One step as a card. Its heading gets the focus, so that the change is noticed without seeing it. */
function StepCard({ step, moved, title, children }: { step: Step; moved: boolean; title: string; children: ReactNode }) {
  const id = useId();
  const heading = useRef<HTMLHeadingElement>(null);
  useEffect(() => {
    if (moved) heading.current?.focus();
  }, [moved]);
  return (
    <section className="cw-card cw-step" aria-labelledby={id}>
      <p className="cw-footnote">
        {
          /* translators: 1: number of this step, 2: number of steps */
          sprintf(__("Step %1$s of %2$s", "crawlward"), formatNumber(step), formatNumber(3))
        }
      </p>
      <h2 id={id} ref={heading} tabIndex={-1}>
        {title}
      </h2>
      {children}
    </section>
  );
}

interface AccessProps {
  access: Access;
  canKeep: boolean;
  canWatch: boolean;
  on: boolean;
  disabled: boolean;
  onChange: (access: Access) => void;
}

function AccessChoice({ access, canKeep, canWatch, on, disabled, onChange }: AccessProps) {
  const id = useId();
  const options: { value: Access; name: string; text: string }[] = [
    ...(canKeep
      ? [
          {
            value: "keep" as const,
            name: __("Keep my current rules", "crawlward"),
            text: on ? __("Nothing changes. Blocking stays on.", "crawlward") : __("Nothing changes. You keep watching, and nothing is blocked.", "crawlward"),
          },
        ]
      : []),
    ...(["balanced", "strict", "open"] as const).map((value) => ({ value, name: presetName(value), text: presetText(value) })),
    ...(canWatch
      ? [
          {
            value: "watch" as const,
            name: __("Just watch for now", "crawlward"),
            text: __("Nothing is blocked. You see who visits and can decide later.", "crawlward"),
          },
        ]
      : []),
  ];
  return (
    <fieldset className="cw-options" disabled={disabled}>
      <legend className="screen-reader-text">{__("Who may read your site?", "crawlward")}</legend>
      {options.map(({ value, name, text }) => (
        <label key={value}>
          <input type="radio" name={id} checked={access === value} aria-describedby={`${id}-${value}`} aria-labelledby={`${id}-${value}-name`} onChange={() => onChange(value)} />
          <span>
            <strong id={`${id}-${value}-name`}>{name}</strong>
            {value === "balanced" && <em>{__("Recommended", "crawlward")}</em>}
            <span id={`${id}-${value}`}>{text}</span>
          </span>
        </label>
      ))}
    </fieldset>
  );
}
