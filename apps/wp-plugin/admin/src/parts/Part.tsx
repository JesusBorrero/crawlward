import { useId } from "react";
import type { ReactNode } from "react";

/** A white card with a heading that names it. */
export function Part({ title, anchor, children }: { title: string; anchor?: string; children: ReactNode }) {
  const id = useId();
  return (
    <section className="cw-card" id={anchor} aria-labelledby={id}>
      <h2 id={id}>{title}</h2>
      {children}
    </section>
  );
}
