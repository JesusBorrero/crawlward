import { screen, waitFor } from "@testing-library/react";
import { useState } from "react";
import { expect, it, vi } from "vitest";
import { ApiError } from "../src/api.js";
import { useAction } from "../src/app/useAction.js";
import type { ActionOptions } from "../src/app/useAction.js";
import { ActionError } from "../src/parts/ErrorView.js";
import { deferred, open } from "./kit.js";

function show(options: Partial<ActionOptions<string>>) {
  const all: ActionOptions<string> = { send: vi.fn().mockResolvedValue("ok"), onDone: vi.fn(), ...options };
  const Screen = () => {
    const action = useAction();
    return (
      <>
        <button disabled={action.busy} onClick={() => action.run(all)}>Go</button>
        <button onClick={() => action.run(all)}>Go twice</button>
        <ActionError error={action.error} />
      </>
    );
  };
  return { ...open(Screen), ...all };
}
const go = () => screen.getByRole("button", { name: "Go" });
const confirmSeo = (...names: string[]) => new ApiError("crawlward_confirm_seo_block", "", 409, { bots: names.map((name) => ({ id: name.toLowerCase(), name })) });

it("sends one request for two clicks, and says when it is done", async () => {
  const answer = deferred<string>();
  const { user, send, onDone } = show({ send: vi.fn(() => answer.promise), done: "Saved." });
  await user.click(go());
  await user.click(screen.getByRole("button", { name: "Go twice" }));
  expect(send).toHaveBeenCalledTimes(1);
  expect(go()).toBeDisabled();
  await answer.resolve("ok");
  expect(onDone).toHaveBeenCalledWith("ok");
  expect(screen.getByRole("status")).toHaveTextContent("Saved.");
  expect(go()).toBeEnabled();
});

it("search engines: asks, starts on Cancel, and Esc sends nothing more", async () => {
  const { user, send, onDone } = show({ send: vi.fn().mockRejectedValue(confirmSeo("Googlebot")) });
  await user.click(go());
  const dialog = await screen.findByRole("dialog");
  expect(dialog).toHaveTextContent("Blocking Googlebot can remove your site from its search results.");
  expect(screen.getByRole("button", { name: "Cancel" })).toHaveFocus();
  await user.keyboard("{Escape}");
  await waitFor(() => expect(screen.queryByRole("dialog")).not.toBeInTheDocument());
  expect(send).toHaveBeenCalledTimes(1);
  expect(onDone).not.toHaveBeenCalled();
  expect(go()).toBeEnabled();
});

it("sends the bots that were shown, and asks again when others turn up", async () => {
  const send = vi.fn().mockRejectedValueOnce(confirmSeo("Googlebot")).mockRejectedValueOnce(confirmSeo("Googlebot", "Bingbot")).mockResolvedValueOnce("ok");
  const { user, onDone } = show({ send });
  await user.click(go());
  await user.click(await screen.findByRole("button", { name: "Block Googlebot anyway" }));
  expect(send).toHaveBeenLastCalledWith(["googlebot"]);
  await user.click(await screen.findByRole("button", { name: "Block them anyway" }));
  expect(send).toHaveBeenLastCalledWith(["googlebot", "bingbot"]);
  await waitFor(() => expect(onDone).toHaveBeenCalledWith("ok"));
});

it("old rules: warns before anything is sent", async () => {
  const { user, send } = show({ dormant: true });
  await user.click(go());
  expect(await screen.findByRole("dialog")).toHaveTextContent("rules you saved earlier");
  expect(send).not.toHaveBeenCalled();
  await user.click(screen.getByRole("button", { name: "Turn blocking on" }));
  await waitFor(() => expect(send).toHaveBeenCalledTimes(1));
});

it("a saved change is never offered again", async () => {
  const { user } = show({ send: vi.fn().mockRejectedValue(new ApiError("crawlward_saved", "", 500)) });
  await user.click(go());
  expect(await screen.findByText("Your change is saved.")).toBeInTheDocument();
  expect(screen.getByRole("button", { name: "Reload page" })).toBeInTheDocument();
  expect(screen.queryByRole("button", { name: "Try again" })).not.toBeInTheDocument();
});

it("an ended session asks for a reload", async () => {
  const { user } = show({ send: vi.fn().mockRejectedValue(new ApiError("rest_cookie_invalid_nonce", "", 403)) });
  await user.click(go());
  expect(await screen.findByText("Your session has ended.")).toBeInTheDocument();
  expect(screen.getByRole("button", { name: "Reload page" })).toBeInTheDocument();
});

it.each(["crawlward_suggestion_changed", "crawlward_no_suggestion", "crawlward_not_blocking"])("%s loads the present state again", async (code) => {
  const onStale = vi.fn();
  const { user } = show({ send: vi.fn().mockRejectedValue(new ApiError(code, "", 409)), onStale });
  await user.click(go());
  await waitFor(() => expect(onStale).toHaveBeenCalled());
  expect(screen.getByRole("status")).not.toBeEmptyDOMElement();
});

it("the focus is not lost when the button that was used is gone or was disabled meanwhile", async () => {
  const { user } = show({ send: vi.fn(async () => { (document.activeElement as HTMLElement).blur(); return "ok"; }) });
  await user.click(go());
  await waitFor(() => expect(go()).toHaveFocus());
});

it("if the button is gone, the screen gets the focus", async () => {
  const Screen = () => {
    const [done, setDone] = useState(false);
    const { run, busy } = useAction();
    return done ? <p>Done</p> : <button disabled={busy} onClick={() => run({ send: async () => "ok", onDone: () => setDone(true) })}>Go</button>;
  };
  const { user } = open(Screen);
  await user.click(go());
  await screen.findByText("Done");
  await waitFor(() => expect(document.querySelector(".cw-screen")).toHaveFocus());
});
