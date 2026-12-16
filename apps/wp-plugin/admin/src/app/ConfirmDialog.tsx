import { Button, Modal } from "@wordpress/components";
import { __ } from "@wordpress/i18n";
import { useEffect, useRef } from "react";
import { Link } from "./route.js";
import type { Question } from "./shared.js";

/** The safe answer has the focus; Esc and the close button mean it too. */
export function ConfirmDialog({ question, answer }: { question: Question; answer: (yes: boolean) => void }) {
  const cancel = useRef<HTMLButtonElement>(null);
  useEffect(() => cancel.current?.focus(), []);
  const no = () => answer(false);
  return (
    <Modal title={question.title} onRequestClose={no} focusOnMount={false} className="cw-dialog">
      <div className="cw-dialog-body">{question.body}</div>
      {question.link && (
        <p>
          <Link to={question.link.to} onFollow={no}>
            {question.link.label}
          </Link>
        </p>
      )}
      <div className="cw-dialog-buttons">
        <Button ref={cancel} variant="tertiary" onClick={no}>
          {question.cancelLabel ?? __("Cancel", "crawlward")}
        </Button>
        <Button variant="primary" isDestructive={question.danger ?? false} onClick={() => answer(true)}>
          {question.confirmLabel}
        </Button>
      </div>
    </Modal>
  );
}
