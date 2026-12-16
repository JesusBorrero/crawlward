import { expect, it } from "vitest";
import { lostExceptions, presetState, sameDraft, toDraft, toRequest, withPreset } from "../src/logic/draft.js";
import { sample } from "./samples.js";

const rules = sample("rules");
const saved = toDraft(rules);

it("a change taken back is not a change", () => {
  const changed = { ...saved, categories: { ...saved.categories, training: "allow" as const } };
  expect(sameDraft(saved, changed)).toBe(false);
  expect(sameDraft(saved, { ...changed, categories: { ...changed.categories, training: "block" } })).toBe(true);
});

it("the order of exceptions does not matter, their content does", () => {
  const a = { ...saved, overrides: { gptbot: "allow" as const, ccbot: "block" as const } };
  expect(sameDraft(a, { ...a, overrides: { ccbot: "block", gptbot: "allow" } })).toBe(true);
  expect(sameDraft(a, { ...a, overrides: { gptbot: "allow" } })).toBe(false);
  expect(sameDraft(a, { ...a, overrides: { gptbot: "allow", claudebot: "block" } })).toBe(false);
});

it("a starting point replaces everything, exceptions included", () => {
  const mine = { ...saved, overrides: { gptbot: "allow" as const }, block_spoofed: false };
  expect(lostExceptions(mine)).toEqual(["gptbot"]);
  const strict = withPreset("strict", rules.presets);
  expect(strict).toEqual({ preset: "strict", categories: rules.presets.strict.categories, overrides: {}, block_spoofed: true });
  expect(presetState(strict, rules.presets)).toBe("same");
  expect(presetState({ ...strict, block_spoofed: false }, rules.presets)).toBe("changed");
});

it("sends the starting point the form was filled from", () => {
  expect(toRequest(withPreset("strict", rules.presets), true)).toEqual({
    preset: "strict", categories: rules.presets.strict.categories, overrides: {}, block_spoofed: true, enforce: true,
  });
});
