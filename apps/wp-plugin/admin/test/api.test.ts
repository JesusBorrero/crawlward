import apiFetch from "@wordpress/api-fetch";
import { afterEach, beforeAll, beforeEach, expect, it, vi } from "vitest";
import { api, ApiError, downloadUrl } from "../src/api.js";
import { errorText } from "../src/words.js";
import { sample } from "./samples.js";

const server = vi.fn<(url: string, init: RequestInit) => Promise<Response>>();

beforeAll(() => {
  const nonce = apiFetch.createNonceMiddleware("n0nce");
  apiFetch.use(nonce);
  Object.assign(apiFetch, { nonceMiddleware: nonce }); // As WordPress does on the page.
  apiFetch.use(apiFetch.createRootURLMiddleware("http://site.test/wp-json/"));
});
beforeEach(() => vi.stubGlobal("fetch", server));
afterEach(() => {
  server.mockReset();
  vi.unstubAllGlobals();
});
const answer = (body: unknown, status = 200) => server.mockResolvedValueOnce(new Response(typeof body === "string" ? body : JSON.stringify(body), { status }));
const last = () => {
  const [url, init] = server.mock.lastCall!;
  return { url: new URL(url), method: init.method ?? "GET", body: init.body ? JSON.parse(String(init.body)) : null, headers: new Headers(init.headers) };
};

it("asks for a screen", async () => {
  answer(sample("overview"));
  expect((await api.overview(30)).operators[0]!.name).toBe("OpenAI");
  expect(last().url.pathname).toBe("/wp-json/crawlward/v1/overview");
  expect(last().url.searchParams.get("days")).toBe("30");
  expect(last().headers.get("X-WP-Nonce")).toBe("n0nce");
});

it("sends a change as JSON by POST", async () => {
  answer(sample("rules"));
  await api.botRule("gptbot", { action: null });
  expect(last()).toMatchObject({ method: "POST", body: { action: null } });
  expect(last().url.pathname).toBe("/wp-json/crawlward/v1/rules/bots/gptbot");
});

it("api errors keep code and data", async () => {
  answer({ code: "crawlward_confirm_seo_block", message: "Sure?", data: { status: 409, bots: [{ id: "googlebot", name: "Googlebot" }] } }, 409);
  const error = await api.preset({ preset: "strict" }).catch((e: unknown) => e);
  expect(error).toBeInstanceOf(ApiError);
  expect(error).toMatchObject({ code: "crawlward_confirm_seo_block", status: 409, data: { bots: [{ id: "googlebot" }] } });
});

it("an answer that is not JSON, or none at all, is a network problem", async () => {
  answer("<h1>502</h1>", 502);
  await expect(api.health()).rejects.toMatchObject({ code: "network" });
  server.mockRejectedValueOnce(new TypeError("Failed to fetch"));
  await expect(api.health()).rejects.toMatchObject({ code: "network" });
});

it("words errors by code", () => {
  const error = (code: string, status = 500) => errorText(new ApiError(code, "server text", status));
  expect(error("crawlward_saved")).toEqual({ text: "Your change is saved.", next: "reload" });
  expect(error("rest_cookie_invalid_nonce", 403)).toEqual({ text: "Your session has ended.", next: "reload" });
  expect(error("anything", 401)).toEqual({ text: "Your session has ended.", next: "reload" });
  expect(error("crawlward_database")).toEqual({ text: "Visit data could not be read.", next: "health" });
  expect(error("crawlward_not_saved").text).toBe("WordPress did not keep the change.");
  expect(error("something_new")).toEqual({ text: "server text", next: "retry" });
  expect(errorText(new ApiError("something_new", "", 500)).text).toBe("Something went wrong.");
});

it("download address", () => {
  const url = new URL(downloadUrl("bots", { from: "2026-12-01" }));
  expect(url.pathname).toBe("/wp-json/crawlward/v1/export/bots");
  expect(Object.fromEntries(url.searchParams)).toEqual({ from: "2026-12-01", _wpnonce: "n0nce" });
});

it("download address with plain permalinks", () => {
  window.crawlwardAdmin.restUrl = "http://site.test/index.php?rest_route=/crawlward/v1";
  const url = downloadUrl("pages", {});
  expect(url.split("?")).toHaveLength(2);
  expect(Object.fromEntries(new URL(url).searchParams)).toEqual({ rest_route: "/crawlward/v1/export/pages", _wpnonce: "n0nce" });
});
