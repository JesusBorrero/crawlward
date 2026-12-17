import { ADMIN_RESPONSES } from "@crawlward/shared";
import type * as S from "@crawlward/shared";
import { ADMIN_SAMPLES } from "../../../../packages/shared/test/fixtures/admin-samples.js";

interface Bodies {
  overview: S.OverviewResponse;
  operators: S.OperatorsResponse;
  bots: S.BotsResponse;
  bot: S.BotResponse;
  pages: S.PagesResponse;
  rules: S.RulesResponse;
  settings: S.SettingsResponse;
  "settings-saved": S.SettingsSavedResponse;
  onboarding: S.OnboardingResponse;
  suggestions: S.SuggestionsResponse;
  health: S.HealthResponse;
  email: S.EmailResponse;
  "email-test": S.EmailTestResponse;
  check: S.CheckResponse;
  "usage-ping": S.UsagePingResponse;
}

/** A body the server could really send: the shared sample with changes, refused when it breaks the schema. */
export function sample<K extends keyof Bodies>(name: K, change: (body: Bodies[K]) => void = () => {}): Bodies[K] {
  const body = structuredClone(ADMIN_SAMPLES[name]) as unknown as Bodies[K];
  change(body);
  return ADMIN_RESPONSES[name].parse(body) as Bodies[K];
}

export const ratioRow = (changes: Partial<S.AdminRatioRow> = {}): S.AdminRatioRow => ({
  operator_id: "openai", name: "OpenAI", read: 1240, blocked: 0, visits: 3, ratio: 1240 / 3, state: "ratio", search_excluded: false, since: null, ...changes,
});

export const suggestion = (changes: Partial<S.AdminSuggestion> = {}): S.AdminSuggestion => ({
  operator_id: "openai", name: "OpenAI", reason: "ratio", read: 1240, visits: 3, ratio: 1240 / 3,
  block: [{ id: "gptbot", name: "GPTBot" }],
  keep: [{ id: "oai-searchbot", name: "OAI-SearchBot" }, { id: "chatgpt-user", name: "ChatGPT-User" }],
  period: { from: "2026-11-13", to: "2026-12-12" }, search_excluded: false, ...changes,
});
