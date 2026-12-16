import type { HealthResponse } from "@crawlward/shared";
import { api } from "../api.js";
import type { Fix } from "./warnings.js";

export type Repair = Extract<Fix, { run: string }>["run"];

/** Does what a fix button promises, then tests it. */
export async function repair(what: Repair): Promise<HealthResponse> {
  if (what === "cache_switch") {
    await api.saveSettings({ cache_autoconfig: true });
    return (await api.check("cache")).health;
  }
  return (await api.check(what)).health;
}
