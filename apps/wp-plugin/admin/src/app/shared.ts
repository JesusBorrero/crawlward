import type { AdminEnforcement } from "@crawlward/shared";
import { createContext, useContext } from "react";
import type { ReactNode } from "react";
import type { Route } from "./route.js";

export interface Question {
  title: string;
  body: ReactNode;
  confirmLabel: string;
  cancelLabel?: string;
  danger?: boolean;
  /** A way to look before deciding; using it answers "no". */
  link?: MessageLink;
}
export interface MessageLink {
  label: string;
  to: Partial<Route>;
}

/** What every screen can use. */
export interface Shared {
  route: Route;
  navigate: (to: Partial<Route>) => void;
  /** Set while the open screen has unsaved changes. */
  setDirty: (dirty: boolean) => void;
  enforcement: AdminEnforcement;
  setEnforcement: (enforcement: AdminEnforcement) => void;
  /** Shows a short message, also read out by screen readers. */
  say: (text: string, link?: MessageLink) => void;
  /** Asks in a dialog; false when cancelled. */
  confirm: (question: Question) => Promise<boolean>;
  /** Whether setup was finished or skipped before; it can be run again. */
  setupDone: boolean;
  finishSetup: () => void;
}

export const SharedContext = createContext<Shared | null>(null);

export function useShared(): Shared {
  const shared = useContext(SharedContext);
  if (!shared) throw new Error("outside <App>");
  return shared;
}
