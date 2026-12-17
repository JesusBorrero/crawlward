import type * as S from "@crawlward/shared";
import apiFetch from "@wordpress/api-fetch";
import { boot } from "./boot.js";

/** A failed request: what went wrong by code, with the server's details. No answer, or an unreadable one, is `network`. */
export class ApiError extends Error {
  override name = "ApiError";
  constructor(
    readonly code: string,
    message: string,
    readonly status: number,
    readonly data: Record<string, unknown> = {},
  ) {
    super(message);
  }
}

/** Codes api-fetch itself uses when there is no usable answer. */
const NO_ANSWER = ["fetch_error", "invalid_json", "offline_error", "unknown_error"];

function toApiError(thrown: unknown): ApiError {
  const { code, message, data } = (thrown ?? {}) as { code?: unknown; message?: unknown; data?: Record<string, unknown> | null };
  if (typeof code !== "string" || NO_ANSWER.includes(code)) return new ApiError("network", "", 0);
  const details = data && typeof data === "object" ? data : {};
  return new ApiError(code, typeof message === "string" ? message : "", Number(details.status) || 0, details);
}

async function request<T>(path: string, data?: object): Promise<T> {
  try {
    return await apiFetch<T>({ path: `/crawlward/v1${path}`, ...(data && { method: "POST", data }) });
  } catch (thrown) {
    throw toApiError(thrown);
  }
}

export type Days = 7 | 30;
export type FileName = "bots" | "pages" | "visitors";
export type CheckName = "cache" | "cache_config" | "referrals" | "llms" | "registry";

export const api = {
  overview: (days: Days) => request<S.OverviewResponse>(`/overview?days=${days}`),
  operators: (days: Days) => request<S.OperatorsResponse>(`/operators?days=${days}`),
  bots: (days: Days) => request<S.BotsResponse>(`/bots?days=${days}`),
  bot: (id: string, days: Days) => request<S.BotResponse>(`/bots/${encodeURIComponent(id)}?days=${days}`),
  pages: (days: Days) => request<S.PagesResponse>(`/pages?days=${days}`),
  rules: () => request<S.RulesResponse>("/rules"),
  saveRules: (body: S.RulesSaveRequest) => request<S.RulesResponse>("/rules", body),
  preset: (body: S.PresetRequest) => request<S.RulesResponse>("/rules/preset", body),
  botRule: (id: string, body: S.BotRuleRequest) => request<S.RulesResponse>(`/rules/bots/${encodeURIComponent(id)}`, body),
  enforcement: (body: S.EnforcementRequest) => request<S.RulesResponse>("/rules/enforcement", body),
  accept: (id: string, body: S.AcceptRequest) => request<S.SuggestionsResponse>(`/suggestions/${encodeURIComponent(id)}/accept`, body),
  dismiss: (id: string) => request<S.SuggestionsResponse>(`/suggestions/${encodeURIComponent(id)}/dismiss`, {}),
  settings: () => request<S.SettingsResponse>("/settings"),
  saveSettings: (body: S.SettingsPatchRequest) => request<S.SettingsSavedResponse>("/settings", body),
  onboarding: () => request<S.OnboardingResponse>("/onboarding"),
  completeSetup: () => request<S.OnboardingResponse>("/onboarding", { completed: true }),
  email: () => request<S.EmailResponse>("/email"),
  testEmail: () => request<S.EmailTestResponse>("/email/test", {}),
  usagePing: () => request<S.UsagePingResponse>("/usage-ping"),
  health: () => request<S.HealthResponse>("/health"),
  check: (name: CheckName) => request<S.CheckResponse>(`/health/checks/${name}`, {}),
};

/** Address of a CSV file. Made at the moment of the click: the session key in it is renewed while the page is open. */
export function downloadUrl(file: FileName, range: { from?: string; to?: string }): string {
  const url = new URL(boot().restUrl);
  const path = `/export/${file}`;
  const route = url.searchParams.get("rest_route"); // Plain permalinks.
  if (route === null) url.pathname += path;
  else url.searchParams.set("rest_route", route + path);
  for (const [key, day] of Object.entries(range)) if (day) url.searchParams.set(key, day);
  const { nonceMiddleware } = apiFetch as unknown as { nonceMiddleware?: { nonce: string } };
  url.searchParams.set("_wpnonce", nonceMiddleware?.nonce ?? "");
  return url.href;
}

/** Fetches a CSV file. A plain link would replace the screen with the server's raw answer when something is wrong. */
export async function download(file: FileName, range: { from?: string; to?: string }): Promise<{ content: Blob; name: string }> {
  let answer: Response;
  try {
    answer = await fetch(downloadUrl(file, range));
    if (answer.ok) {
      const name = /filename="([^"]+)"/.exec(answer.headers.get("content-disposition") ?? "")?.[1];
      return { content: await answer.blob(), name: name ?? `crawlward-${file}.csv` };
    }
  } catch {
    throw new ApiError("network", "", 0);
  }
  throw toApiError(await answer.json().catch(() => null));
}
