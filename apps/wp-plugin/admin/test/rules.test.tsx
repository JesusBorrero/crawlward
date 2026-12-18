import type { RulesResponse } from "@crawlward/shared";
import { screen, waitFor, within } from "@testing-library/react";
import { expect, it, vi } from "vitest";
import { api, ApiError } from "../src/api.js";
import { Rules } from "../src/screens/Rules.js";
import { deferred, open } from "./kit.js";
import { sample } from "./samples.js";

type Bot = RulesResponse["bots"][number];
const bot = (id: string, name: string, category: Bot["category"] = "training"): Bot => ({
  id, name, operator_name: `${name} company`, category, robots_only: false, rule: { action: "allow", reason: "allowed", override: null },
});
const BOTS = [bot("gptbot", "GPTBot"), bot("ccbot", "CCBot"), bot("oai-searchbot", "OAI-SearchBot", "ai_search"), bot("googlebot", "Googlebot", "seo_search"), bot("bingbot", "Bingbot", "seo_search")];

const rules = (change: (r: RulesResponse) => void = () => {}) =>
  sample("rules", (r) => {
    r.bots = BOTS;
    r.robots.conflicts = [];
    change(r);
  });
const off = (r: RulesResponse) => (r.enforcement = { on: false, dormant_rules: false, allows_all: false });

async function show(change?: (r: RulesResponse) => void) {
  const load = vi.spyOn(api, "rules").mockResolvedValue(rules(change));
  const save = vi.spyOn(api, "saveRules").mockResolvedValue(rules());
  const enforcement = vi.spyOn(api, "enforcement").mockImplementation(async ({ on }) => rules((r) => (r.enforcement = { on, dormant_rules: false, allows_all: false })));
  const result = open({ rules: Rules }, "&tab=rules");
  await screen.findByRole("heading", { name: "Start from" });
  return { ...result, load, save, enforcement };
}
const button = (name: string | RegExp) => screen.getByRole("button", { name });
const noButton = (name: string | RegExp) => expect(screen.queryByRole("button", { name })).not.toBeInTheDocument();
const part = (name: string) => screen.getByRole("region", { name });

it("nothing is sent before Save rules", async () => {
  const { user, save } = await show();
  noButton("Save rules");
  await user.click(button("Block AI search"));
  expect(screen.getByText("You have unsaved changes")).toBeInTheDocument();
  expect(save).not.toHaveBeenCalled();
  await user.click(button("Save rules"));
  expect(save).toHaveBeenCalledWith(expect.objectContaining({ preset: "balanced", enforce: true, categories: expect.objectContaining({ ai_search: "block", training: "block" }) }));
  await waitFor(() => noButton("Save rules"));
  expect(screen.getByRole("status")).toHaveTextContent("Your rules are saved.");
});

it("the bar goes when the change is taken back or discarded", async () => {
  const { user } = await show();
  await user.click(button("Block AI search"));
  await user.click(button("Allow AI search"));
  noButton("Save rules");
  await user.click(button("Block AI search"));
  await user.click(button("Discard"));
  noButton("Save rules");
  expect(button("Allow AI search")).toHaveAttribute("aria-pressed", "true");
});

it("while off, saving and starting are two choices", async () => {
  const { user, save } = await show(off);
  await user.click(button("Block AI search"));
  noButton("Save rules");
  await user.click(button("Save without blocking"));
  expect(save).toHaveBeenLastCalledWith(expect.objectContaining({ enforce: false }));
});

it("save and start blocking", async () => {
  const { user, save } = await show(off);
  await user.click(button("Block AI search"));
  await user.click(button("Save and start blocking"));
  expect(save).toHaveBeenLastCalledWith(expect.objectContaining({ enforce: true }));
  expect(await screen.findByText("Blocking is on", { selector: ".cw-state span" })).toBeInTheDocument();
});

it("names the starting point, and says when it was changed", async () => {
  const { user } = await show();
  expect(button(/^Balanced/)).toHaveAttribute("aria-pressed", "true");
  await user.click(button("Block AI search"));
  expect(screen.getByText("Balanced, changed by you")).toBeInTheDocument();
  expect(button(/^Balanced/)).toHaveAttribute("aria-pressed", "false");
});

it("a starting point that clears exceptions asks first and lists five", async () => {
  const ids = ["a", "b", "c", "d", "e", "f", "g"];
  const { user } = await show((r) => {
    r.bots = [...BOTS, ...ids.map((id) => bot(id, `Bot ${id}`))];
    r.policy.overrides = Object.fromEntries(ids.map((id) => [id, "block" as const]));
  });
  await user.click(button(/^Strict/));
  const dialog = await screen.findByRole("dialog");
  expect(dialog).toHaveTextContent("Bot e");
  expect(dialog).not.toHaveTextContent("Bot f");
  expect(dialog).toHaveTextContent("and 2 more");
  await user.click(within(dialog).getByRole("button", { name: "Cancel" }));
  noButton("Save rules");
  await user.click(button(/^Strict/));
  await user.click(within(await screen.findByRole("dialog")).getByRole("button", { name: "Use Strict" }));
  expect(button("Save rules")).toBeInTheDocument();
  expect(screen.queryByText("Bot a")).not.toBeInTheDocument();
});

it("without exceptions a starting point does not ask", async () => {
  const { user } = await show();
  await user.click(button(/^Strict/));
  expect(screen.queryByRole("dialog")).not.toBeInTheDocument();
  expect(button("Block AI search")).toHaveAttribute("aria-pressed", "true");
});

it("pausing is immediate and keeps unsaved changes", async () => {
  const { user, enforcement } = await show();
  await user.click(button("Block AI search"));
  await user.click(button("Pause blocking"));
  expect(enforcement).toHaveBeenCalledWith({ on: false });
  expect(await screen.findByRole("button", { name: "Start blocking" })).toBeDisabled();
  expect(button("Block AI search")).toHaveAttribute("aria-pressed", "true");
  expect(button("Save and start blocking")).toBeInTheDocument();
  expect(screen.getByText("Only watching, nothing is blocked", { selector: ".cw-state span" })).toBeInTheDocument();
});

it("starting is immediate", async () => {
  const { user, enforcement } = await show(off);
  await user.click(button("Start blocking"));
  expect(enforcement).toHaveBeenCalledWith({ on: true });
  expect(await screen.findByRole("button", { name: "Pause blocking" })).toBeEnabled();
});

it("leaving with unsaved changes asks", async () => {
  const { user } = await show();
  await user.click(button("Block AI search"));
  await user.click(screen.getByRole("link", { name: "Bots" }));
  expect(await screen.findByRole("dialog", { name: "Leave without saving?" })).toBeInTheDocument();
});

it("a failed save keeps the form", async () => {
  const { user, save } = await show();
  save.mockRejectedValueOnce(new ApiError("crawlward_not_saved", "", 500));
  await user.click(button("Block AI search"));
  await user.click(button("Save rules"));
  expect(await screen.findByRole("alert")).toHaveTextContent("WordPress did not keep the change.");
  expect(button("Block AI search")).toHaveAttribute("aria-pressed", "true");
  expect(button("Save rules")).toBeEnabled();
});

it("cannot be changed while it is being saved", async () => {
  const { user, save } = await show();
  const answer = deferred<RulesResponse>();
  save.mockReturnValueOnce(answer.promise);
  await user.click(button("Block AI search"));
  await user.click(button("Save rules"));
  expect(button("Allow AI training")).toBeDisabled();
  await answer.resolve(rules());
  expect(button("Allow AI training")).toBeEnabled();
});

it("blocking search engines is confirmed by name", async () => {
  const { user, save } = await show();
  save.mockRejectedValueOnce(new ApiError("crawlward_confirm_seo_block", "", 409, { bots: [{ id: "googlebot", name: "Googlebot" }] }));
  await user.click(button("Block Search engines"));
  await user.click(button("Save rules"));
  await user.click(await screen.findByRole("button", { name: "Block Googlebot anyway" }));
  expect(save).toHaveBeenLastCalledWith(expect.objectContaining({ confirm_seo_block: ["googlebot"] }));
});

it("damaged rules can be replaced, also by what the form shows", async () => {
  const { user, save } = await show((r) => {
    off(r);
    r.policy_invalid = true;
    r.policy = r.presets.open;
  });
  expect(screen.getByText(/Your saved rules are damaged, so nothing is blocked/)).toBeInTheDocument();
  expect(part("Nothing is blocked")).not.toHaveTextContent("Start blocking to use");
  expect(button("Start blocking")).toBeDisabled();
  await user.click(button("Save without blocking"));
  expect(save).toHaveBeenCalledWith(expect.objectContaining({ preset: "open" }));
});

it("names a few known bots of each purpose and counts the rest", async () => {
  await show((r) => (r.bots = [...BOTS, bot("zzz", "Zzz"), bot("claudebot", "ClaudeBot"), bot("yyy", "Yyy")]));
  expect(part("Rules by purpose")).toHaveTextContent("GPTBot, ClaudeBot, CCBot and 2 more");
  expect(part("Rules by purpose")).toHaveTextContent("Googlebot and Bingbot");
});

it("exceptions: add, change, remove", async () => {
  const { user, save } = await show();
  const list = part("Exceptions for single bots");
  await user.type(within(list).getByRole("combobox"), "GPT");
  await user.click(await screen.findByRole("option", { name: /GPTBot/ }));
  expect(button("Allow GPTBot")).toHaveAttribute("aria-pressed", "true"); // Training is blocked, so an exception allows.
  await user.click(button("Block GPTBot"));
  await user.click(button("Save rules"));
  expect(save).toHaveBeenCalledWith(expect.objectContaining({ overrides: { gptbot: "block" } }));
});

it("an exception for a bot no longer on the list can be removed", async () => {
  const { user } = await show((r) => (r.policy.overrides = { "old-bot": "block" }));
  expect(part("Exceptions for single bots")).toHaveTextContent("old-bot");
  await user.click(button("Remove the exception for old-bot"));
  expect(button("Save rules")).toBeInTheDocument();
});

it("without a bot list there is nothing to choose from", async () => {
  await show((r) => (r.bots = []));
  const list = part("Exceptions for single bots");
  expect(within(list).queryByRole("combobox")).not.toBeInTheDocument();
  expect(list).toHaveTextContent("There is no usable bot list");
});

it("robots.txt: what is added, and from which rules", async () => {
  const { user } = await show((r) => (r.robots.block = "User-agent: GPTBot\nDisallow: /"));
  expect(part("robots.txt")).toHaveTextContent("Crawlward adds these lines");
  expect(part("robots.txt")).not.toHaveTextContent("from your saved rules");
  await user.click(button("Block AI search"));
  expect(part("robots.txt")).toHaveTextContent("from your saved rules");
});

it.each([true, false])("robots.txt: explains the training signal when it is sent: %s", async (sent) => {
  await show((r) => (r.robots = { mode: "virtual", block: "User-agent: GPTBot\nDisallow: /", conflicts: [], training_signal: sent }));
  const text = "The __usage_ai-training lines ask AI companies not to train on your pages. Google, Microsoft, OpenAI and Anthropic have said they will support it.";
  if (sent) expect(part("robots.txt")).toHaveTextContent(text);
  else expect(part("robots.txt")).not.toHaveTextContent("__usage");
});

it("robots.txt: nothing to add, and nothing yet", async () => {
  await show((r) => (r.robots.block = ""));
  expect(part("robots.txt")).toHaveTextContent("Your rules add nothing to robots.txt.");
});

it("robots.txt: while only watching nothing is added yet", async () => {
  await show((r) => {
    off(r);
    r.robots.block = "User-agent: GPTBot\nDisallow: /";
  });
  expect(part("robots.txt")).toHaveTextContent("Crawlward will add these lines once blocking is on");
});

it.each([
  ["physical", "a real robots.txt file"],
  ["not_root", "not at the root of your domain"],
] as const)("robots.txt: %s gives the text to copy", async (mode, why) => {
  const { user } = await show((r) => (r.robots = { mode, block: "User-agent: GPTBot\nDisallow: /", conflicts: [], training_signal: false }));
  expect(part("robots.txt")).toHaveTextContent(why);
  await user.click(button("Copy the lines"));
  expect(await navigator.clipboard.readText()).toBe("User-agent: GPTBot\nDisallow: /");
  expect(screen.getByRole("status")).toHaveTextContent("Copied.");
});

it("robots.txt: a shared name is left out, and both bots are named", async () => {
  await show((r) => (r.robots.conflicts = [{ token: "CloudVertexBot", blocked: [{ id: "a", name: "Bot A" }], allowed: [{ id: "b", name: "Bot B" }] }]));
  expect(part("robots.txt")).toHaveTextContent("CloudVertexBot is shared by Bot A, which you block, and Bot B, which you allow, so it is left out.");
});

const llms = (change: Partial<RulesResponse["llms"]>) => (r: RulesResponse) => Object.assign(r.llms, { enabled: true, mode: "virtual", conflicts: [], check: null, preview: "# Site" }, change);

it.each([
  [{ mode: "discouraged" }, "asks search engines not to index it", "Reading settings"],
  [{ mode: "plain_permalinks" }, "plain permalinks or permalinks that start with /index.php/", "Permalink settings"],
  [{ mode: "physical" }, "A real llms.txt file", null],
  [{ mode: "not_root" }, "not at the root of your domain", null],
  [{ conflicts: ["yoast"] }, "Yoast SEO already makes an llms.txt", null],
  [{ check: { result: "ours", http: 200, time: 1 } }, "Your llms.txt is online.", null],
  [{ check: { result: "other", http: 200, time: 1 } }, "Something else answers", null],
  [{ check: { result: "missing", http: 404, time: 1 } }, "Nothing answers", null],
  [{ check: { result: "error", http: 0, time: 1 } }, "does not let the site visit itself", null],
] as const)("llms.txt: %j", async (change, text, link) => {
  await show(llms(change as Partial<RulesResponse["llms"]>));
  expect(part("llms.txt")).toHaveTextContent(text);
  if (link) expect(within(part("llms.txt")).getByRole("link", { name: link })).toBeInTheDocument();
});

it("llms.txt: the preview, or that it could not be read", async () => {
  await show(llms({ preview: null }));
  expect(part("llms.txt")).toHaveTextContent("could not be read");
});

it("llms.txt is switched at once, then tested, and keeps unsaved rules", async () => {
  const { user, load } = await show(llms({ enabled: false }));
  const health = sample("health", (h) => (h.llms = { enabled: true, mode: "virtual", conflicts: [], check: { result: "ours", http: 200, time: 1 } }));
  const saveSettings = vi.spyOn(api, "saveSettings").mockResolvedValue(sample("settings-saved"));
  const check = vi.spyOn(api, "check").mockResolvedValue({ outcome: "ours", health });
  await user.click(button("Block AI search"));
  await user.click(screen.getByRole("checkbox", { name: /Offer an llms\.txt/ }));
  expect(saveSettings).toHaveBeenCalledWith({ llms_txt: true });
  expect(check).toHaveBeenCalledWith("llms");
  expect(await screen.findByText("Your llms.txt is online.")).toBeInTheDocument();
  expect(button("Save rules")).toBeInTheDocument();
  expect(load).toHaveBeenCalledTimes(1);
});

it("a late llms.txt answer does not bring back the rules from before saving", async () => {
  const { user, save } = await show((r) => {
    off(r);
    llms({ enabled: false })(r);
  });
  const tested = deferred<Awaited<ReturnType<typeof api.check>>>();
  vi.spyOn(api, "saveSettings").mockResolvedValue(sample("settings-saved"));
  vi.spyOn(api, "check").mockReturnValue(tested.promise);
  save.mockResolvedValue(rules((r) => (r.policy.categories = { ...r.policy.categories, ai_search: "block" })));
  await user.click(screen.getByRole("checkbox", { name: /Offer an llms\.txt/ }));
  await user.click(button("Block AI search"));
  await user.click(button("Save and start blocking"));
  await waitFor(() => noButton("Save and start blocking"));
  await tested.resolve({ outcome: "ours", health: sample("health", (h) => (h.llms = { enabled: true, mode: "virtual", conflicts: [], check: { result: "ours", http: 200, time: 1 } })) });
  expect(screen.getByText("Your llms.txt is online.")).toBeInTheDocument();
  expect(button("Block AI search")).toHaveAttribute("aria-pressed", "true");
  expect(button("Pause blocking")).toBeInTheDocument();
  expect(within(screen.getByRole("banner")).getByText("Blocking is on")).toBeInTheDocument();
});

it("the header follows also when the screen was left before the answer", async () => {
  const { user, enforcement } = await show();
  const paused = deferred<RulesResponse>();
  enforcement.mockReturnValue(paused.promise);
  await user.click(button("Pause blocking"));
  await user.click(screen.getByRole("link", { name: "Health" }));
  await paused.resolve(rules(off));
  expect(screen.getByText("Only watching, nothing is blocked")).toBeInTheDocument();
});

it("removing an exception or discarding keeps the focus on the screen", async () => {
  const { user } = await show((r) => (r.policy.overrides = { ccbot: "allow" }));
  await user.click(button("Remove the exception for CCBot"));
  await waitFor(() => expect(part("Exceptions for single bots")).toContainElement(document.activeElement as HTMLElement));
  await user.click(button("Discard"));
  await waitFor(() => expect(document.activeElement).not.toBe(document.body));
});
