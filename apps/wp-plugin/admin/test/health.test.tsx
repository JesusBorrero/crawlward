import type { HealthResponse } from "@crawlward/shared";
import { act, screen, waitFor, within } from "@testing-library/react";
import { expect, it, vi } from "vitest";
import { api, ApiError } from "../src/api.js";
import { Health } from "../src/screens/Health.js";
import { deferred, open } from "./kit.js";
import { sample } from "./samples.js";

const adapter = (id: string, name: string, change: Partial<HealthResponse["cache"]["adapters"][number]> = {}) => ({
  id, name, active: true, supported: true, added_count: 160, applied: 1765512000, error: null, pending_revert: false, pending_rules: false, ...change,
});
const well = (h: HealthResponse) => {
  h.warnings = [];
  h.cache.hosts = [];
};
const health = (change: (h: HealthResponse) => void = well) => sample("health", change);

async function show(change?: (h: HealthResponse) => void) {
  const load = vi.spyOn(api, "health").mockResolvedValue(health(change));
  const result = open({ health: Health }, "&tab=health");
  await screen.findByRole("region", { name: "Seeing every visit" });
  return { ...result, load };
}
const part = (name: string) => screen.getByRole("region", { name });
const check = (name: string) => within(part(name)).getByRole("button", { name: /Check now/ });

it("says when everything works", async () => {
  await show();
  expect(screen.getByText("Everything is working")).toBeInTheDocument();
});

it("lists every problem with what it means and its fix, pointing inside this screen", async () => {
  await show((h) => {
    h.warnings = [
      { code: "proxy", data: { total: 10, behind_proxy: 9, suggested_header: "X-Forwarded-For" } },
      { code: "registry_stale", data: { error: "HTTP 500" } },
      { code: "counting_broken", data: { result: "no_script" } },
      { code: "counting_unconfirmed", data: {} },
    ];
  });
  expect(screen.queryByText("Everything is working")).not.toBeInTheDocument();
  const list = part("4 things need a look");
  expect(list).toHaveTextContent("Many visits come through a proxy we don't know");
  expect(list).toHaveTextContent("A 0 may be wrong until the first visitor arrives.");
  expect(within(list).getByRole("link", { name: "Choose where addresses come from" })).toHaveAttribute("href", "#cw-addresses");
  expect(within(list).getByRole("link", { name: "See below" })).toHaveAttribute("href", "#cw-counting");
  expect(list).toHaveTextContent("Technical reason: HTTP 500");
  expect(within(list).getByRole("button", { name: "Check now" })).toBeInTheDocument();
  expect(document.getElementById("cw-addresses")).toBe(part("Visitor addresses"));
});

it("one check at a time per part, the others stay usable", async () => {
  const answer = deferred<{ outcome: string; health: HealthResponse }>();
  const run = vi.spyOn(api, "check").mockReturnValue(answer.promise);
  const { user } = await show();
  await user.click(check("Seeing every visit"));
  expect(run).toHaveBeenCalledWith("cache");
  expect(within(part("Seeing every visit")).getByRole("button", { name: /half a minute/ })).toBeDisabled();
  expect(check("Counting visitors")).toBeEnabled();
  await answer.resolve({ outcome: "cached", health: health((h) => { well(h); h.cache.selftest.result = "cached"; }) });
  expect(screen.getByRole("status")).toHaveTextContent("Some bot visits are hidden from us.");
  expect(part("Seeing every visit")).toHaveTextContent("Some bot visits are hidden from us.");
});

it.each([
  ["disabled", "switched off in Settings"],
  ["busy", "still running"],
  ["unsigned_build", "cannot download bot list updates"],
  ["registry_missing", "the list of AI bots is missing"],
  ["failed", "did not work"],
  ["not_modified", "Checked."],
])("the outcome %s is said in words", async (outcome, text) => {
  vi.spyOn(api, "check").mockResolvedValue({ outcome, health: health() });
  const { user } = await show();
  await user.click(check("Bot list"));
  await waitFor(() => expect(screen.getByRole("status")).toHaveTextContent(text));
});

it("a failed check shows its error beside the button", async () => {
  vi.spyOn(api, "check").mockRejectedValue(new ApiError("network", "", 0));
  const { user } = await show();
  await user.click(check("Bot list"));
  expect(await within(part("Bot list")).findByRole("alert")).toHaveTextContent("did not answer");
});

it("the cache switch names the plugins it changes, and tests afterwards", async () => {
  const save = vi.spyOn(api, "saveSettings").mockResolvedValue(sample("settings-saved"));
  const run = vi.spyOn(api, "check").mockResolvedValue({ outcome: "ok", health: health((h) => { well(h); h.cache.enabled = true; }) });
  const { user } = await show((h) => {
    well(h);
    h.cache.enabled = false;
    h.cache.adapters = [adapter("wp-super-cache", "WP Super Cache", { added_count: 0, applied: null }), adapter("wp-rocket", "WP Rocket", { active: false })];
  });
  const cache = part("Seeing every visit");
  expect(cache).toHaveTextContent("Changes the settings of WP Super Cache");
  expect(cache).not.toHaveTextContent("WP Rocket");
  await user.click(within(cache).getByRole("checkbox", { name: "Keep my cache plugin configured" }));
  expect(save).toHaveBeenCalledWith({ cache_autoconfig: true });
  expect(run).toHaveBeenCalledWith("cache");
  await waitFor(() => expect(within(part("Seeing every visit")).getByRole("checkbox")).toBeChecked());
});

it("a cache plugin that refused: our sentence, its own reason under Details", async () => {
  await show((h) => {
    well(h);
    h.cache.adapters = [adapter("wp-super-cache", "WP Super Cache", { error: "wp-cache-config.php is not writable" })];
  });
  const cache = part("Seeing every visit");
  expect(cache).toHaveTextContent("WP Super Cache could not be configured");
  const reason = within(cache).getByText("wp-cache-config.php is not writable");
  expect(reason.closest("details")).not.toBeNull();
});

it("says when an undo waits for an inactive plugin", async () => {
  await show((h) => {
    well(h);
    h.cache.adapters = [adapter("wp-rocket", "WP Rocket", { active: false, pending_revert: true })];
  });
  expect(part("Seeing every visit")).toHaveTextContent("WP Rocket: our changes will be undone when the plugin is active again.");
});

it.each([
  ["wp-super-cache", "WP Super Cache", "Simple"],
  ["wp-fastest-cache", "WP Fastest Cache", "14 bots"],
  ["litespeed-cache", "LiteSpeed Cache", "OpenLiteSpeed"],
  ["w3-total-cache", "W3 Total Cache", "nginx"],
])("the note about %s only when it is active", async (id, name, text) => {
  const { unmount } = await show((h) => {
    well(h);
    h.cache.adapters = [adapter(id, name)];
  });
  expect(part("Seeing every visit")).toHaveTextContent(text);
  unmount();
  await show((h) => {
    well(h);
    h.cache.adapters = [adapter(id, name, { active: false })];
  });
  expect(part("Seeing every visit")).not.toHaveTextContent(text);
});

it("always says what the test and the numbers leave out", async () => {
  await show();
  const cache = part("Seeing every visit");
  expect(cache).toHaveTextContent("Search engines still get cached pages, so their numbers are lower than reality.");
  expect(cache).toHaveTextContent("may not have passed through a CDN");
});

it("names the host, and says what multisite cannot do", async () => {
  await show((h) => {
    well(h);
    h.cache.hosts = ["kinsta"];
    h.cache.multisite_unsupported = true;
    h.cache.selftest.result = "cached";
  });
  const cache = part("Seeing every visit");
  expect(cache).toHaveTextContent("Your host, Kinsta, keeps copies");
  expect(cache).toHaveTextContent("network of sites");
  expect(within(cache).queryByRole("checkbox")).not.toBeInTheDocument();
});

it("visitor addresses: the suggested choice is marked, and saved at once", async () => {
  const save = vi.spyOn(api, "saveSettings").mockResolvedValue(sample("settings-saved"));
  const { user, load } = await show((h) => {
    well(h);
    h.ip = { trusted_header: null, visits: { total: 10, behind_proxy: 9 }, headers_present: ["X-Forwarded-For"], suggested_header: "X-Forwarded-For" };
  });
  const addresses = part("Visitor addresses");
  expect(addresses).toHaveTextContent("9 of 10 visits");
  expect(addresses).toHaveTextContent("otherwise anyone can fake an address");
  await user.click(within(addresses).getByRole("radio", { name: "X-Forwarded-For (suggested)" }));
  expect(save).toHaveBeenCalledWith({ trusted_header: "X-Forwarded-For" });
  await waitFor(() => expect(load).toHaveBeenCalledTimes(2));
});

it("parts that could not be read say so, the others are still shown", async () => {
  await show((h) => {
    well(h);
    h.referrals = null;
    h.ip.visits = null;
    h.spoof_gate.companies = null;
  });
  for (const name of ["Counting visitors", "Visitor addresses", "Fake bots"]) expect(part(name)).toHaveTextContent("could not be read");
  expect(part("Bot list")).toHaveTextContent("2026.12.11-1");
});

it("bot list: a build without signing keys says it cannot download updates", async () => {
  await show((h) => {
    well(h);
    h.registry.signed_build = false;
  });
  expect(part("Bot list")).toHaveTextContent("This build cannot download bot list updates. The list that came with the plugin is used.");
  expect(part("Bot list")).not.toHaveTextContent("No update downloaded yet");
});

it("fake bots: active or waiting, per company", async () => {
  await show((h) => {
    well(h);
    h.spoof_gate.companies = [
      { operator_id: "openai", name: "OpenAI", state: "active", last_verified: 1765512000, fake: 2 },
      { operator_id: "google", name: "Google", state: "waiting", last_verified: null, fake: 0 },
    ];
  });
  const table = within(part("Fake bots"));
  expect(table.getByRole("row", { name: /OpenAI/ })).toHaveTextContent("Blocked");
  expect(table.getByRole("row", { name: /Google/ })).toHaveTextContent("Waiting for a real visit");
});

it("a part that was never tested says so once", async () => {
  await show((h) => {
    well(h);
    h.referrals = { status: "unconfirmed", result: "unknown", time: null, broken: null };
  });
  expect(within(part("Counting visitors")).getAllByText(/Not tested yet/)).toHaveLength(1);
});

it("fake bots while nothing is blocked", async () => {
  await show((h) => {
    well(h);
    h.spoof_gate.on = false;
  });
  expect(within(part("Fake bots")).getByRole("row", { name: /OpenAI/ })).toHaveTextContent("Can be blocked");
  expect(part("Fake bots")).toHaveTextContent("counted, not blocked");
});

it("counting switched off leads to Settings", async () => {
  await show((h) => {
    well(h);
    h.referrals = { status: "off", result: "unknown", time: null, broken: null };
  });
  const counting = part("Counting visitors");
  expect(counting).toHaveTextContent("switched off");
  expect(within(counting).getByRole("link", { name: "Settings" })).toBeInTheDocument();
  expect(within(counting).queryByRole("button")).not.toBeInTheDocument();
});

it("a check that another one holds up asks again instead of showing the old result as new", async () => {
  const { user } = await show((h) => {
    well(h);
    h.cache.selftest.result = "cached";
  });
  const run = vi.spyOn(api, "check").mockResolvedValueOnce({ outcome: "busy", health: health() }).mockResolvedValueOnce({ outcome: "ok", health: health() });
  vi.useFakeTimers({ shouldAdvanceTime: true });
  try {
    await user.click(check("Seeing every visit"));
    await act(() => vi.advanceTimersByTimeAsync(3000));
    await waitFor(() => expect(run).toHaveBeenCalledTimes(2));
    expect(await screen.findByRole("status")).toHaveTextContent("Bot visits reach us.");
  } finally {
    vi.useRealTimers();
  }
});

it("a fix whose test never gets its turn does not claim the problem is still there", async () => {
  const broken = (h: HealthResponse) => {
    h.warnings = [{ code: "cache_cached", data: { plugins: [{ id: "wp-super-cache", name: "WP Super Cache" }], hosts: [] } }];
  };
  const { user } = await show(broken);
  vi.spyOn(api, "saveSettings").mockResolvedValue(sample("settings-saved"));
  vi.spyOn(api, "check").mockResolvedValue({ outcome: "busy", health: health(broken) });
  vi.useFakeTimers({ shouldAdvanceTime: true });
  try {
    await user.click(screen.getByRole("button", { name: "Fix WP Super Cache" }));
    await act(() => vi.advanceTimersByTimeAsync(9500));
    await waitFor(() => expect(screen.getByRole("status")).toHaveTextContent("Another check is still running. Please try again in a minute."));
  } finally {
    vi.useRealTimers();
  }
});
