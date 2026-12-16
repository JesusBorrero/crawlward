import { __ } from "@wordpress/i18n";

/** Outlines of the content while it loads. */
export function Skeleton() {
  return (
    <div className="cw-skeleton" aria-busy="true">
      <span className="screen-reader-text">{__("Loading…", "crawlward")}</span>
      <div className="cw-card" />
      <div className="cw-card is-tall" />
    </div>
  );
}
