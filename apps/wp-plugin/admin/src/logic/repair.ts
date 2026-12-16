import type { CheckResponse } from "@crawlward/shared";
import { api } from "../api.js";
import { testCache } from "./cacheTest.js";
import type { Fix } from "./warnings.js";

export type Repair = Extract<Fix, { run: string }>["run"];

/** Does what a fix button promises, then tests it. */
export async function repair(what: Repair): Promise<CheckResponse> {
  if (what !== "cache_switch") return api.check(what);
  await api.saveSettings({ cache_autoconfig: true });
  return testCache();
}
