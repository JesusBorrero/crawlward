import { useCallback, useEffect, useRef, useState } from "react";
import type { ReactNode } from "react";
import type { ApiError } from "../api.js";
import { ErrorView } from "../parts/ErrorView.js";
import { Skeleton } from "../parts/Skeleton.js";

export interface Load<T> {
  data: T | null;
  error: ApiError | null;
  busy: boolean;
  reload: () => void;
  /** Shows the answer to a change. An older request still on its way no longer counts. */
  set: (data: T) => void;
}

/** Loads whenever `key` changes; the old data stays until the new one is there. */
export function useLoad<T>(key: string, load: () => Promise<T>): Load<T> {
  const [state, setState] = useState<Pick<Load<T>, "data" | "error" | "busy">>({ data: null, error: null, busy: true });
  const [attempt, setAttempt] = useState(0);
  const current = useRef(0);
  const request = useRef(load);
  request.current = load;

  useEffect(() => {
    const mine = ++current.current;
    setState(({ data }) => ({ data, error: null, busy: true }));
    request.current().then(
      (data) => mine === current.current && setState({ data, error: null, busy: false }),
      (error: ApiError) => mine === current.current && setState({ data: null, error, busy: false }),
    );
    return () => {
      current.current++;
    };
  }, [key, attempt]);

  const reload = useCallback(() => setAttempt((n) => n + 1), []);
  const set = useCallback((data: T) => {
    current.current++;
    setState({ data, error: null, busy: false });
  }, []);
  return { ...state, reload, set };
}

/** Outlines, the error, or the content (dimmed while newer data is on its way). */
export function Loaded<T>({ load, children }: { load: Load<T>; children: (data: T) => ReactNode }) {
  if (load.error) return <ErrorView error={load.error} retry={load.reload} />;
  if (load.data === null) return <Skeleton />;
  return (
    <div className={load.busy ? "cw-busy" : undefined} aria-busy={load.busy}>
      {children(load.data)}
    </div>
  );
}
