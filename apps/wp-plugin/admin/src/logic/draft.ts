import type { AdminPolicy, PresetName, RulesResponse, RulesSaveRequest } from "@crawlward/shared";

/** The Rules form: what would be saved. */
export type Draft = Pick<AdminPolicy, "preset" | "categories" | "overrides" | "block_spoofed">;
type Presets = RulesResponse["presets"];

const pick = ({ preset, categories, overrides, block_spoofed }: AdminPolicy): Draft => ({ preset, categories, overrides, block_spoofed });
export const toDraft = (rules: Pick<RulesResponse, "policy">): Draft => pick(rules.policy);
export const withPreset = (name: PresetName, presets: Presets): Draft => pick(presets[name]);

const sameActions = (a: Record<string, string>, b: Record<string, string>): boolean =>
  Object.keys(a).length === Object.keys(b).length && Object.entries(a).every(([key, action]) => b[key] === action);
export const sameDraft = (a: Draft, b: Draft): boolean =>
  a.preset === b.preset && a.block_spoofed === b.block_spoofed && sameActions(a.categories, b.categories) && sameActions(a.overrides, b.overrides);

/** Whether the form still is the starting point it was filled from. */
export const presetState = (draft: Draft, presets: Presets): "same" | "changed" => (sameDraft(draft, withPreset(draft.preset, presets)) ? "same" : "changed");

/** Bots whose exceptions a starting point would remove. */
export const lostExceptions = (draft: Draft): string[] => Object.keys(draft.overrides);

export const toRequest = (draft: Draft, enforce: boolean): RulesSaveRequest => ({ ...draft, enforce });

export const blocksNothing = ({ categories, overrides, block_spoofed }: Draft): boolean =>
  !block_spoofed && ![...Object.values(categories), ...Object.values(overrides)].includes("block");

/** Names people may have heard of, the rest is counted. */
const WELL_KNOWN = [
  "gptbot", "claudebot", "ccbot", "google-extended", "bytespider",
  "oai-searchbot", "perplexitybot", "claude-searchbot",
  "chatgpt-user", "claude-user", "perplexity-user",
  "diffbot", "firecrawlagent", "tavilybot",
  "facebookexternalhit", "googleother", "deepseekbot",
  "googlebot", "bingbot", "duckduckbot", "applebot",
];
const rank = (id: string): number => (WELL_KNOWN.includes(id) ? WELL_KNOWN.indexOf(id) : WELL_KNOWN.length);
export function knownFirst<T extends { id: string }>(bots: T[], most: number): { shown: T[]; more: number } {
  const shown = [...bots].sort((a, b) => rank(a.id) - rank(b.id)).slice(0, most);
  return { shown, more: bots.length - shown.length };
}
