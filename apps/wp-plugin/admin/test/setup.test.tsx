import type { HealthResponse, OnboardingResponse, RulesResponse } from "@crawlward/shared";
import { act, screen, waitFor, within } from "@testing-library/react";
import { afterEach, beforeEach, expect, it, vi } from "vitest";
import type { MockInstance } from "vitest";
import { api, ApiError } from "../src/api.js";
import { SetupWizard } from "../src/screens/SetupWizard.js";
import { deferred, open } from "./kit.js";
import { sample } from "./samples.js";

type Cache = HealthResponse["cache"];
const plugin = (change: Partial<Cache["adapters"][number]> = {}) => ({
  id: "wp-super-cache", name: "WP Super Cache", active: true, supported: true, added_count: 0, applied: null, error: null, pending_revert: false, pending_rules: false, ...change,
});
const answer = (result: Cache["selftest"]["result"], change: (cache: Cache) => void = () => {}) => ({
  outcome: result,
  health: sample("health", (h) => {
    Object.assign(h.cache, { enabled: false, adapters: [], hosts: [], multisite_unsupported: false });
    h.cache.selftest.result = result;
    change(h.cache);
  }),
});

const blocking = (r: RulesResponse) => {
  r.enforcement = { on: true, dormant_rules: false, allows_all: false };
  r.policy_invalid = false;
  r.policy.overrides = {};
};

interface Start {
  again?: boolean;
  onboarding?: (o: OnboardingResponse) => void;
  rules?: (r: RulesResponse) => void;
}
async function show({ again = false, onboarding, rules = blocking }: Start = {}) {
  window.crawlwardAdmin.setupDone = again;
  vi.spyOn(api, "onboarding").mockResolvedValue(
    sample("onboarding", (o) => {
      o.enforcement = { on: again, dormant_rules: false, allows_all: false };
      onboarding?.(o);
    }),
  );
  const loadRules = vi.spyOn(api, "rules").mockResolvedValue(sample("rules", rules));
  const complete = vi.spyOn(api, "completeSetup").mockResolvedValue(sample("onboarding"));
  const preset = vi.spyOn(api, "preset").mockResolvedValue(sample("rules", blocking));
  const enforcement = vi.spyOn(api, "enforcement").mockResolvedValue(sample("rules", (r) => (r.enforcement = { on: false, dormant_rules: true, allows_all: false })));
  const save = vi.spyOn(api, "saveSettings").mockResolvedValue(sample("settings-saved"));
  const result = open({ setup: SetupWizard, overview: () => <p>the overview</p> }, again ? "&view=setup" : "");
  await screen.findByRole("heading", { name: "Can we see every bot visit?" });
  return { ...result, loadRules, complete, preset, enforcement, save };
}
type User = Awaited<ReturnType<typeof show>>["user"];
const press = (user: User, name: string | RegExp) => user.click(screen.getByRole("button", { name }));
const toRules = async (user: User) => {
  await press(user, "Continue");
  await screen.findByRole("heading", { name: "Who may read your site?" });
};
const toExtras = async (user: User) => {
  await toRules(user);
  await press(user, "Apply Balanced");
  await screen.findByRole("heading", { name: "A few extras" });
};

let check: MockInstance<typeof api.check>;
beforeEach(() => {
  check = vi.spyOn(api, "check").mockResolvedValue(answer("ok"));
});
afterEach(() => {
  vi.useRealTimers();
});

it("tests by itself, once, and does not make anyone wait", async () => {
  const slow = deferred<ReturnType<typeof answer>>();
  check.mockReturnValue(slow.promise);
  const { user } = await show();
  await waitFor(() => expect(check).toHaveBeenCalledWith("cache")); // It starts just after the screen appears.
  expect(screen.getByText(/up to half a minute/)).toBeInTheDocument();
  await toRules(user);
  await press(user, "Back");
  await slow.resolve(answer("ok"));
  expect(screen.getByText("Bot visits reach us.")).toBeInTheDocument();
  expect(check).toHaveBeenCalledTimes(1);
});

it("a result that arrives is read out", async () => {
  await show();
  expect((await screen.findByText("Bot visits reach us.")).closest('[aria-live="polite"]')).not.toBeNull();
});

it("ok behind Cloudflare: says what the test leaves out", async () => {
  check.mockResolvedValue(answer("ok", (cache) => (cache.hosts = ["cloudflare"])));
  await show();
  expect(await screen.findByText("This test may not have passed through Cloudflare, so its cache is not covered.")).toBeInTheDocument();
});

it("copies kept by a plugin: says what changes, fixes it and tests again", async () => {
  check.mockResolvedValueOnce(answer("cached", (cache) => (cache.adapters = [plugin()])));
  const { user, save } = await show();
  expect(await screen.findByText("Some bot visits are hidden from us.")).toBeInTheDocument();
  expect(screen.getByText(/Readers and search engines keep the fast pages/)).toBeInTheDocument();
  expect(screen.getByText(/undo/)).toBeInTheDocument();
  await press(user, "Fix WP Super Cache");
  expect(save).toHaveBeenCalledWith({ cache_autoconfig: true });
  expect(check).toHaveBeenCalledTimes(2);
  expect(await screen.findByText("Fixed. Bot visits reach us now.")).toBeInTheDocument();
  expect(screen.queryByRole("button", { name: /Fix/ })).not.toBeInTheDocument();
});

it("a fix that did not work gives the reason, and does not offer the same again", async () => {
  check.mockResolvedValueOnce(answer("cached", (cache) => (cache.adapters = [plugin()])));
  check.mockResolvedValueOnce(answer("cached", (cache) => Object.assign(cache, { enabled: true, adapters: [plugin({ error: "wp-cache-config.php is not writable" })] })));
  const { user } = await show();
  await screen.findByText("Some bot visits are hidden from us.");
  await press(user, "Fix WP Super Cache");
  expect(await screen.findByText("That did not work yet. You can continue; Health shows what is left to do.")).toBeInTheDocument();
  expect(screen.getByText("Technical reason: wp-cache-config.php is not writable")).toBeInTheDocument();
  expect(screen.queryByRole("button", { name: /Fix/ })).not.toBeInTheDocument();
});

it("copies kept by the host", async () => {
  check.mockResolvedValue(answer("cached", (cache) => (cache.hosts = ["kinsta"])));
  await show();
  expect(await screen.findByText("Your host, Kinsta, keeps copies of your pages. Ask its support to exclude AI bots from the page cache.")).toBeInTheDocument();
});

it("copies in a network of sites: promises nothing we can't do there", async () => {
  check.mockResolvedValue(answer("cached", (cache) => Object.assign(cache, { multisite_unsupported: true, adapters: [plugin()] })));
  await show();
  expect(await screen.findByText(/The numbers are lower than reality/)).toBeInTheDocument();
  expect(screen.getByText("In a network of sites we can't configure cache plugins. Exclude AI bots in the plugin's own settings.")).toBeInTheDocument();
  expect(screen.queryByText(/we can set it up for you/)).not.toBeInTheDocument();
  expect(screen.queryByRole("button", { name: /Fix/ })).not.toBeInTheDocument();
});

it("copies, with an unknown cause: the numbers are too low, and which plugins we can set up", async () => {
  check.mockResolvedValue(answer("cached"));
  await show();
  expect(await screen.findByText(/The numbers are lower than reality/)).toBeInTheDocument();
  expect(screen.getByText(/WP Rocket, LiteSpeed Cache/)).toBeInTheDocument();
  expect(screen.queryByRole("button", { name: /Fix/ })).not.toBeInTheDocument();
});

it("a host that does not let the site visit itself is no fault", async () => {
  check.mockResolvedValue(answer("error"));
  await show();
  expect(await screen.findByText("We could not test this: your host does not let the site visit itself.")).toBeInTheDocument();
  expect(screen.getByText(/The numbers may still be right/)).toBeInTheDocument();
  expect(screen.queryByRole("alert")).not.toBeInTheDocument();
});

it("another check still running: asks again three times, 3 seconds apart", async () => {
  check.mockResolvedValue({ ...answer("cached"), outcome: "busy" });
  vi.useFakeTimers({ shouldAdvanceTime: true });
  await show();
  expect(await screen.findByText("Still checking…")).toBeInTheDocument();
  expect(check).toHaveBeenCalledTimes(1);
  for (const calls of [2, 3, 4]) {
    await act(() => vi.advanceTimersByTimeAsync(3000));
    expect(check).toHaveBeenCalledTimes(calls);
  }
  expect(screen.getByText("The test is taking longer than usual. You can continue; the result will be on Health.")).toBeInTheDocument();
  await act(() => vi.advanceTimersByTimeAsync(20000));
  expect(check).toHaveBeenCalledTimes(4);
});

it("a check that could not be asked for can be tried again", async () => {
  check.mockRejectedValueOnce(new ApiError("network", "", 0));
  const { user } = await show();
  await screen.findByRole("alert");
  await press(user, "Try again");
  expect(await screen.findByText("Bot visits reach us.")).toBeInTheDocument();
});

it("Balanced is recommended and selected; the button names what it does", async () => {
  const { user, preset, loadRules } = await show();
  await toRules(user);
  expect(screen.getByRole("radio", { name: /Balanced/ })).toBeChecked();
  expect(screen.getByText("Recommended")).toBeInTheDocument();
  expect(screen.queryByRole("radio", { name: /Keep my current rules/ })).not.toBeInTheDocument();
  await user.click(screen.getByRole("radio", { name: /Strict/ }));
  await press(user, "Apply Strict");
  expect(preset).toHaveBeenCalledWith({ preset: "strict" });
  expect(await screen.findByRole("heading", { name: "A few extras" })).toHaveFocus();
  expect(loadRules).not.toHaveBeenCalled();
});

it("rules that could not be saved keep the step and the choice", async () => {
  const { user, preset } = await show();
  preset.mockRejectedValueOnce(new ApiError("network", "", 0));
  await toRules(user);
  await user.click(screen.getByRole("radio", { name: /Strict/ }));
  await press(user, "Apply Strict");
  expect(await screen.findByRole("alert")).toBeInTheDocument();
  expect(screen.getByRole("radio", { name: /Strict/ })).toBeChecked();
});

it("just watching sends nothing while nothing is blocked", async () => {
  const { user, preset, enforcement } = await show();
  await toRules(user);
  await user.click(screen.getByRole("radio", { name: /Just watch for now/ }));
  await press(user, "Continue without blocking");
  await screen.findByRole("heading", { name: "A few extras" });
  expect(preset).not.toHaveBeenCalled();
  expect(enforcement).not.toHaveBeenCalled();
});

it("just watching pauses blocking that was switched on one step earlier", async () => {
  const { user, enforcement } = await show();
  await toExtras(user);
  await press(user, "Back");
  await user.click(screen.getByRole("radio", { name: /Just watch for now/ }));
  await press(user, "Continue without blocking");
  expect(enforcement).toHaveBeenCalledWith({ on: false });
});

it("Finish saves the three switches, then marks setup finished", async () => {
  const { user, save, complete } = await show();
  await toExtras(user);
  expect(screen.getByRole("checkbox", { name: "Weekly email" })).not.toBeChecked();
  expect(screen.getByRole("checkbox", { name: "Keep the bot list up to date" })).toBeChecked();
  expect(screen.getByRole("checkbox", { name: "Send anonymous usage numbers" })).not.toBeChecked();
  await user.click(screen.getByRole("checkbox", { name: "Weekly email" }));
  await press(user, "Finish");
  expect(save).toHaveBeenCalledWith({ email_enabled: true, registry_sync: true, usage_ping: false });
  expect(await screen.findByText("the overview")).toBeInTheDocument();
  expect(save.mock.invocationCallOrder[0]!).toBeLessThan(complete.mock.invocationCallOrder[0]!);
  expect(screen.getByRole("status")).toHaveTextContent("You're set. Bots show up here as they visit, usually within a day.");
});

it("a failed save stays on the last step, with the choices kept", async () => {
  const { user, save, complete } = await show();
  save.mockRejectedValueOnce(new ApiError("network", "", 0));
  await toExtras(user);
  await user.click(screen.getByRole("checkbox", { name: "Weekly email" }));
  await press(user, "Finish");
  expect(await screen.findByRole("alert")).toBeInTheDocument();
  expect(screen.getByRole("checkbox", { name: "Weekly email" })).toBeChecked();
  expect(complete).not.toHaveBeenCalled();
});

it("Skip setup changes nothing and never comes back", async () => {
  const { user, save, preset, complete } = await show();
  await press(user, "Skip setup");
  expect(await screen.findByText("the overview")).toBeInTheDocument();
  expect(complete).toHaveBeenCalledTimes(1);
  expect(save).not.toHaveBeenCalled();
  expect(preset).not.toHaveBeenCalled();
});

it("says which step this is, and moves the focus to its heading", async () => {
  const { user } = await show();
  expect(screen.getByText("Step 1 of 3")).toBeInTheDocument();
  await toRules(user);
  expect(screen.getByText("Step 2 of 3")).toBeInTheDocument();
  expect(screen.getByRole("heading", { name: "Who may read your site?" })).toHaveFocus();
});

it("again: the current rules are kept unless others are chosen, and the tabs stay", async () => {
  const { user, preset, enforcement } = await show({ again: true });
  expect(screen.getByRole("navigation", { name: "Crawlward screens" })).toBeInTheDocument();
  await toRules(user);
  expect(await screen.findByRole("radio", { name: /Keep my current rules/ })).toBeChecked();
  await press(user, "Continue");
  await screen.findByRole("heading", { name: "A few extras" });
  expect(preset).not.toHaveBeenCalled();
  expect(enforcement).not.toHaveBeenCalled();
});

it("again: choosing a starting point asks before exceptions go", async () => {
  const withException = (r: RulesResponse) => {
    blocking(r);
    r.policy.overrides = { gptbot: "allow" };
  };
  const { user, preset } = await show({ again: true, rules: withException });
  await toRules(user);
  await user.click(await screen.findByRole("radio", { name: /Balanced/ }));
  await press(user, "Apply Balanced");
  const dialog = await screen.findByRole("dialog");
  expect(dialog).toHaveTextContent("This removes your exceptions");
  expect(dialog).toHaveTextContent("GPTBot");
  await user.click(within(dialog).getByRole("button", { name: "Cancel" }));
  expect(preset).not.toHaveBeenCalled();
  expect(screen.getByRole("heading", { name: "Who may read your site?" })).toBeInTheDocument();
  await press(user, "Apply Balanced");
  await user.click(await screen.findByRole("button", { name: "Use Balanced" }));
  await waitFor(() => expect(preset).toHaveBeenCalledWith({ preset: "balanced" }));
});

it("again, while only watching: one choice for changing nothing, not two", async () => {
  const { user } = await show({
    again: true,
    onboarding: (o) => (o.enforcement = { on: false, dormant_rules: false, allows_all: false }),
    rules: (r) => {
      blocking(r);
      r.enforcement = { on: false, dormant_rules: false, allows_all: false };
    },
  });
  await toRules(user);
  expect(await screen.findByRole("radio", { name: /Keep my current rules/ })).toBeChecked();
  expect(screen.queryByRole("radio", { name: /Just watch/ })).not.toBeInTheDocument();
});

it("again, with damaged rules: they cannot be kept", async () => {
  const { user } = await show({
    again: true,
    rules: (r) => {
      blocking(r);
      r.policy_invalid = true;
    },
  });
  await toRules(user);
  expect(await screen.findByRole("radio", { name: /Balanced/ })).toBeChecked();
  expect(screen.queryByRole("radio", { name: /Keep/ })).not.toBeInTheDocument();
});

it("again: the switches show what is saved, and closing changes nothing", async () => {
  const { user, complete, save } = await show({ again: true, onboarding: (o) => Object.assign(o.settings, { email_enabled: true, registry_sync: false }) });
  await toRules(user);
  await screen.findByRole("radio", { name: /Keep/ });
  await press(user, "Continue");
  expect(await screen.findByRole("checkbox", { name: "Weekly email" })).toBeChecked();
  expect(screen.getByRole("checkbox", { name: "Keep the bot list up to date" })).not.toBeChecked();
  await press(user, "Close setup");
  expect(await screen.findByText("the overview")).toBeInTheDocument();
  expect(complete).not.toHaveBeenCalled();
  expect(save).not.toHaveBeenCalled();
});

it("a fix while another test is running waits for an answer of its own", async () => {
  const before = answer("cached", (cache) => (cache.adapters = [plugin()]));
  check.mockResolvedValueOnce(before).mockResolvedValueOnce({ ...before, outcome: "busy" });
  vi.useFakeTimers({ shouldAdvanceTime: true });
  const { user } = await show();
  await screen.findByText("Some bot visits are hidden from us.");
  await press(user, "Fix WP Super Cache");
  expect(screen.queryByText(/That did not work yet/)).not.toBeInTheDocument();
  await act(() => vi.advanceTimersByTimeAsync(3000));
  expect(await screen.findByText("Fixed. Bot visits reach us now.")).toBeInTheDocument();
});

it("a fix whose test never gets its turn is not called a failure", async () => {
  const before = answer("cached", (cache) => (cache.adapters = [plugin()]));
  check.mockResolvedValueOnce(before).mockResolvedValue({ ...before, outcome: "busy" });
  vi.useFakeTimers({ shouldAdvanceTime: true });
  const { user } = await show();
  await screen.findByText("Some bot visits are hidden from us.");
  await press(user, "Fix WP Super Cache");
  await act(() => vi.advanceTimersByTimeAsync(9500));
  expect(await screen.findByText(/taking longer than usual/)).toBeInTheDocument();
  expect(screen.queryByText(/That did not work yet/)).not.toBeInTheDocument();
});

it("a failed fix is not offered again after going on and back", async () => {
  check.mockResolvedValue(answer("cached", (cache) => (cache.adapters = [plugin()])));
  const { user } = await show();
  await screen.findByText("Some bot visits are hidden from us.");
  await press(user, "Fix WP Super Cache");
  await screen.findByText(/That did not work yet/);
  await toRules(user);
  await press(user, "Back");
  expect(screen.getByText(/That did not work yet/)).toBeInTheDocument();
  expect(screen.queryByRole("button", { name: /Fix/ })).not.toBeInTheDocument();
});

it("Skip opens the tabs even when the site can't save it", async () => {
  const { user, complete } = await show();
  complete.mockRejectedValue(new ApiError("crawlward_not_saved", "", 500));
  await press(user, "Skip setup");
  expect(await screen.findByText("the overview")).toBeInTheDocument();
  expect(screen.getByRole("link", { name: "Health" })).toBeInTheDocument();
  expect(screen.getByRole("status")).toHaveTextContent("Your site did not save that you skipped setup, so it may open again.");
});
