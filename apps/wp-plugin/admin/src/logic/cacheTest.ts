import type { CheckResponse } from "@crawlward/shared";
import { api } from "../api.js";

const MORE = 3;
const PAUSE = 3000;

/**
 * Tests whether bot visits reach us. While another test is running it asks again a few times: what is stored by then
 * is older than the question. The outcome is still "busy" when our turn never came.
 */
export async function testCache(onBusy: () => void = () => {}, wanted: () => boolean = () => true): Promise<CheckResponse> {
  for (let asked = 0; ; asked++) {
    const answer = await api.check("cache");
    if (answer.outcome !== "busy" || asked === MORE || !wanted()) return answer;
    onBusy();
    await new Promise((resolve) => setTimeout(resolve, PAUSE));
    if (!wanted()) return answer;
  }
}
