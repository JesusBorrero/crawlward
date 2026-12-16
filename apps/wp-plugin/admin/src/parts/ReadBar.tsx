import { formatNumber } from "../format.js";

/** Pages read: the number, and a bar compared with the largest. */
export function ReadBar({ value, max }: { value: number; max: number }) {
  return (
    <span className="cw-read">
      <span>{formatNumber(value)}</span>
      <span className="cw-bar" aria-hidden="true">
        <span style={{ width: `${max > 0 ? (100 * value) / max : 0}%` }} />
      </span>
    </span>
  );
}
