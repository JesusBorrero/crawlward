import type { CheckResponse, HealthResponse } from "@crawlward/shared";
import { useCallback, useEffect, useRef, useState } from "react";
import { ApiError } from "../api.js";
import { testCache } from "../logic/cacheTest.js";

export type CacheState = HealthResponse["cache"];
export type CacheCheck =
  | { state: "checking"; again: boolean }
  /** Another check holds the line for longer than we ask. */
  | { state: "slow" }
  | { state: "failed"; error: ApiError }
  | { state: "done"; cache: CacheState };

const result = ({ outcome, health }: CheckResponse): CacheCheck => (outcome === "busy" ? { state: "slow" } : { state: "done", cache: health.cache });

/** Tests once, by itself, whether bot visits reach us. */
export function useCacheCheck() {
  const [check, setCheck] = useState<CacheCheck>({ state: "checking", again: false });
  const run = useRef(0);

  const start = useCallback(async () => {
    const mine = ++run.current;
    const show = (next: CacheCheck) => mine === run.current && setCheck(next);
    show({ state: "checking", again: false });
    try {
      show(result(await testCache(() => show({ state: "checking", again: true }), () => mine === run.current)));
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

  const set = useCallback((answer: CheckResponse) => {
    run.current++;
    setCheck(result(answer));
  }, []);
  return { check, start, set };
}
