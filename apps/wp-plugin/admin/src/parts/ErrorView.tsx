import { Button } from "@wordpress/components";
import { __ } from "@wordpress/i18n";
import type { ApiError } from "../api.js";
import { Link } from "../app/route.js";
import { errorText } from "../words.js";
import type { Next } from "../words.js";

function Help({ next, retry }: { next: Next; retry?: (() => void) | undefined }) {
  switch (next) {
    case "reload":
      return (
        <Button variant="secondary" onClick={() => window.location.reload()}>
          {__("Reload page", "crawlward")}
        </Button>
      );
    case "health":
      return <Link to={{ tab: "health" }}>{__("See Health", "crawlward")}</Link>;
    case "rules":
      return <Link to={{ tab: "rules" }}>{__("Open Rules", "crawlward")}</Link>;
    case "retry":
      return retry ? (
        <Button variant="secondary" onClick={retry}>
          {__("Try again", "crawlward")}
        </Button>
      ) : null;
  }
}

/** In place of content that could not be loaded. */
export function ErrorView({ error, retry }: { error: ApiError; retry?: () => void }) {
  const { text, next } = errorText(error);
  return (
    <div className="cw-error" role="alert">
      <p>{text}</p>
      <Help next={next} retry={retry} />
    </div>
  );
}

/** Next to the button whose change failed; the button itself is the "try again". */
export function ActionError({ error }: { error: ApiError | null }) {
  return error && <ErrorView error={error} />;
}
