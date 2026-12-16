import type { AdminMeta } from "@crawlward/shared";
import { useEffect } from "react";
import { useShared } from "./shared.js";
import { useLoad } from "./useLoad.js";
import type { Load } from "./useLoad.js";

/** useLoad() for answers that also say whether blocking is on: the header follows. */
export function useStats<T extends { meta: AdminMeta }>(key: string, load: () => Promise<T>): Load<T> {
  const result = useLoad(key, load);
  const { setEnforcement } = useShared();
  const enforcement = result.data?.meta.enforcement;
  useEffect(() => {
    if (enforcement) setEnforcement(enforcement);
  }, [enforcement, setEnforcement]);
  return result;
}
