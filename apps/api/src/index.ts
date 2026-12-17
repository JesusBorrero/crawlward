import { app, type Env } from "./app.js";
import { deleteOld } from "./store.js";

export default {
  fetch: app.fetch,
  /** Daily: forget weeks older than two years. */
  scheduled(_controller: ScheduledController, env: Env, ctx: ExecutionContext) {
    ctx.waitUntil(deleteOld(env.DB, Date.now()));
  },
};
