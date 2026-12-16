import { __, sprintf } from "@wordpress/i18n";

interface Props {
  /** What is allowed or blocked; part of the button names for screen readers. */
  name: string;
  blocked: boolean;
  disabled?: boolean;
  onChange: (action: "allow" | "block") => void;
}

/** Allow or Block. */
export function Choice({ name, blocked, disabled = false, onChange }: Props) {
  /* translators: %s: a bot or a kind of bots */
  const allow = sprintf(__("Allow %s", "crawlward"), name);
  /* translators: %s: a bot or a kind of bots */
  const block = sprintf(__("Block %s", "crawlward"), name);
  return (
    <div className="cw-switch" role="group" aria-label={name}>
      <button type="button" aria-label={allow} aria-pressed={!blocked} disabled={disabled} onClick={() => blocked && onChange("allow")}>
        {__("Allow", "crawlward")}
      </button>
      <button type="button" aria-label={block} aria-pressed={blocked} disabled={disabled} onClick={() => !blocked && onChange("block")}>
        {__("Block", "crawlward")}
      </button>
    </div>
  );
}
