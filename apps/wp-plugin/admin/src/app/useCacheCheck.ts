import type { HealthResponse } from "@crawlward/shared";
import { useCallback, useEffect, useRef, useState } from "react";
import { api, ApiError } from "../api.js";

export type CacheState = HealthResponse["cache"];
export type CacheCheck =
  | { state: "checking"; again: boolean }
  /** Another check holds the line for longer than we ask. */
  | { state: "slow" }
  | { state: "failed"; error: ApiError }
  | { state: "done"; cache: CacheState };

const MORE = 3;
const PAUSE = 3000;

/** Tests once, by itself, whether bot visits reach us; while another test is running it asks again a few times. */
export function useCacheCheck() {
  const [check, setCheck] = useState<CacheCheck>({ state: "checking", again: false });
  const run = useRef(0);

  const start = useCallback(async () => {
    const mine = ++run.current;
    const show = (next: CacheCheck) => mine === run.current && setCheck(next);
    show({ state: "checking", again: false });
    try {
      for (let asked = 0; asked <= MORE; asked++) {
        if (asked > 0) await new Promise((resolve) => setTimeout(resolve, PAUSE));
        if (mine !== run.current) return;
        const { outcome, health } = await api.check("cache");
        if (outcome !== "unknown") return void show({ state: "done", cache: health.cache });
        if (asked < MORE) show({ state: "checking", again: true });
      }
      show({ state: "slow" });
    } catch (thrown) {
      show({ state: "failed", error: thrown instanceof ApiError ? thrown : new ApiError("crawlward_internal", "", 0) });
    }
  }, []);

  useEffect(() => {
    void start();
    return () => {
      run.current++;
    };
  }, [start]);

  const set = useCallback((cache: CacheState) => {
    run.current++;
    setCheck({ state: "done", cache });
  }, []);
  return { check, start, set };
}
