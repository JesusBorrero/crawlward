import type { BotResponse } from "@crawlward/shared";
import { __, sprintf } from "@wordpress/i18n";
import { useState } from "react";
import { formatDay, formatNumber } from "../format.js";

type Day = BotResponse["series"][number];

export const KINDS = [
  { id: "verified", label: () => __("Confirmed", "crawlward") },
  { id: "unverifiable", label: () => __("Can't be checked", "crawlward") },
  { id: "fake", label: () => __("Fake", "crawlward") },
] as const;

const total = ({ counts }: Day): number => (counts ? counts.verified + counts.unverifiable + counts.fake : 0);

/** A round number the highest day fits under, with a whole half. */
export function ceiling(highest: number): number {
  for (let step = 1; ; step *= 10) for (const n of [2, 4, 6, 8, 10]) if (n * step >= highest) return n * step;
}

function describe({ day, counts }: Day): string {
  return counts
    ? sprintf(
        /* translators: 1: date, 2-4: numbers of visits */
        __("%1$s: %2$s confirmed, %3$s can't be checked, %4$s fake", "crawlward"),
        formatDay(day),
        formatNumber(counts.verified),
        formatNumber(counts.unverifiable),
        formatNumber(counts.fake),
      )
    : /* translators: %s: date */
      sprintf(__("%s: not updated yet", "crawlward"), formatDay(day));
}

/** Visits per day, stacked. The table below it has the same numbers. */
export function DailyChart({ series }: { series: Day[] }) {
  const [at, setAt] = useState<number | null>(null);
  const top = ceiling(Math.max(...series.map(total)));
  const last = series.length - 1;
  return (
    <div className="cw-chart">
      <ul className="cw-legend">
        {KINDS.map(({ id, label }) => (
          <li key={id} className={`is-${id}`}>
            {label()}
          </li>
        ))}
      </ul>
      <div className="cw-plot" role="group" aria-label={__("Visits per day", "crawlward")} onMouseLeave={() => setAt(null)}>
        {[top, top / 2, 0].map((value) => (
          <span key={value} className="cw-gridline" style={{ bottom: `${(100 * value) / top}%` }} aria-hidden="true">
            {formatNumber(value)}
          </span>
        ))}
        <div className="cw-days">
          {series.map((day, i) => (
            <div
              key={day.day}
              className={day.counts ? "cw-day" : "cw-day is-missing"}
              role="img"
              aria-label={describe(day)}
              tabIndex={0}
              onMouseEnter={() => setAt(i)}
              onFocus={() => setAt(i)}
              onBlur={() => setAt(null)}
            >
              <Stack counts={day.counts} top={top} />
              {at === i && <Tip day={day} end={i > last / 2} />}
            </div>
          ))}
        </div>
      </div>
      <div className="cw-axis" aria-hidden="true">
        <span>{formatDay(series[0]!.day)}</span>
        <span>{last > 0 && formatDay(series[last]!.day)}</span>
      </div>
    </div>
  );
}

function Stack({ counts, top }: { counts: Day["counts"]; top: number }) {
  const drawn = counts ? [...KINDS].reverse().filter(({ id }) => counts[id] > 0) : [];
  return (
    <>
      {drawn.map(({ id }) => (
        <span key={id} className={`cw-mark is-${id}`} style={{ height: `${(100 * counts![id]) / top}%` }} />
      ))}
    </>
  );
}

function Tip({ day: { day, counts }, end }: { day: Day; end: boolean }) {
  return (
    <div className={end ? "cw-tip is-end" : "cw-tip"} aria-hidden="true">
      <span>{formatDay(day)}</span>
      {counts ? (
        KINDS.map(({ id, label }) => (
          <span key={id} className={`is-${id}`}>
            <b>{formatNumber(counts[id])}</b> {label()}
          </span>
        ))
      ) : (
        <span>{__("not updated yet", "crawlward")}</span>
      )}
    </div>
  );
}
