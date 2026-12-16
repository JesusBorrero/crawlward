import { Button } from "@wordpress/components";
import { __ } from "@wordpress/i18n";
import { Component } from "react";
import type { ReactNode } from "react";

/** Keeps a mistake in one screen from taking down the others. */
export class Crash extends Component<{ children: ReactNode }, { broken: boolean }> {
  override state = { broken: false };
  static getDerivedStateFromError() {
    return { broken: true };
  }
  override render() {
    if (!this.state.broken) return this.props.children;
    return (
      <div className="cw-error" role="alert">
        <p>{__("This screen could not be shown. The other tabs still work, and your rules are not affected.", "crawlward")}</p>
        <Button variant="secondary" onClick={() => window.location.reload()}>
          {__("Reload page", "crawlward")}
        </Button>
      </div>
    );
  }
}
