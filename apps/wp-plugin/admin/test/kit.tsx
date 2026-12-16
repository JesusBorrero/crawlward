import { act, render } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import type { ComponentType } from "react";
import { App } from "../src/app/App.js";
import type { Screens } from "../src/app/App.js";

/** The whole app with `screen` on every tab (or only on those named), at an address. */
export function open(screen: ComponentType | Partial<Screens>, query = "") {
  window.history.replaceState(null, "", `/wp-admin/admin.php?page=crawlward${query}`);
  const Empty = () => <p>empty</p>;
  const all = typeof screen === "function" ? screen : Empty;
  const screens: Screens = { overview: all, companies: all, bots: all, pages: all, rules: all, health: all, settings: all, setup: all, ...(typeof screen === "function" ? {} : screen) };
  return { user: userEvent.setup(), ...render(<App screens={screens} />) };
}

/** A promise settled by the test. */
export function deferred<T>() {
  let resolve!: (value: T) => void;
  let reject!: (error: unknown) => void;
  const promise = new Promise<T>((yes, no) => {
    resolve = yes;
    reject = no;
  });
  return { promise, resolve: (value: T) => act(async () => resolve(value)), reject: (error: unknown) => act(async () => reject(error)) };
}
