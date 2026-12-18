import type { RulesResponse } from "@crawlward/shared";
import { Button } from "@wordpress/components";
import { __, sprintf } from "@wordpress/i18n";
import { useShared } from "../app/shared.js";
import { formatList } from "../format.js";
import { copyText } from "../logic/copy.js";
import { Part } from "./Part.js";

type Robots = RulesResponse["robots"];

const WHY: Record<Exclude<Robots["mode"], "virtual">, () => string> = {
  physical: () => __("Your server has a real robots.txt file, which WordPress cannot change. Add these lines to that file yourself:", "crawlward"),
  not_root: () => __("WordPress is not at the root of your domain, where robots.txt has to be. Add these lines to the robots.txt there yourself:", "crawlward"),
};
const names = (bots: { name: string }[]): string => formatList(bots.map((bot) => bot.name));

export function RobotsPart({ robots: { mode, block, training_signal, conflicts }, on, dirty }: { robots: Robots; on: boolean; dirty: boolean }) {
  const { say } = useShared();
  const lines = block.trim();
  const copy = async () => say((await copyText(lines)) ? __("Copied.", "crawlward") : __("Could not copy. Please select the lines and copy them.", "crawlward"));
  const intro =
    mode !== "virtual"
      ? WHY[mode]()
      : on
        ? __("Crawlward adds these lines to your robots.txt:", "crawlward")
        : __("Crawlward will add these lines once blocking is on:", "crawlward");
  return (
    <Part title={__("robots.txt", "crawlward")}>
      <p>{__("This file asks bots to stay away. Polite bots obey; blocking stops the others.", "crawlward")}</p>
      {dirty && <p>{__("This shows what comes from your saved rules, without your unsaved changes.", "crawlward")}</p>}
      {lines === "" ? (
        <p>{__("Your rules add nothing to robots.txt.", "crawlward")}</p>
      ) : (
        <>
          <p>{intro}</p>
          <pre className="cw-text" tabIndex={0}>
            {lines}
          </pre>
          {training_signal && (
            <p>
              {__("The __usage_ai-training lines ask AI companies not to train on your pages. Google, Microsoft, OpenAI and Anthropic have said they will support it.", "crawlward")}
            </p>
          )}
          {mode !== "virtual" && (
            <Button variant="secondary" onClick={copy}>
              {__("Copy the lines", "crawlward")}
            </Button>
          )}
        </>
      )}
      {conflicts.map(({ token, blocked, allowed }) => (
        <p key={token}>
          {sprintf(
            /* translators: 1: name used in robots.txt, 2: bots you block, 3: bots you allow */
            __("%1$s is shared by %2$s, which you block, and %3$s, which you allow, so it is left out.", "crawlward"),
            token,
            names(blocked),
            names(allowed),
          )}
        </p>
      ))}
    </Part>
  );
}
