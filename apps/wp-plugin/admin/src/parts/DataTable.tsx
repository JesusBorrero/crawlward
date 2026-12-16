import { __ } from "@wordpress/i18n";
import { useId, useState } from "react";
import type { ReactNode } from "react";

export interface Column<T> {
  id: string;
  label: string;
  render: (row: T) => ReactNode;
  /** Makes the column sortable. */
  value?: (row: T) => string | number;
  numeric?: boolean;
  /** For columns of buttons: the label is for screen readers only. */
  hideLabel?: boolean;
}
interface Details<T> {
  render: (row: T) => ReactNode;
  /** Text of the button that opens them; without it, the first cell itself is the button. */
  label?: string;
}
interface Props<T> {
  caption: string;
  /** For captions already visible as a heading. */
  hideCaption?: boolean;
  columns: Column<T>[];
  rows: T[];
  rowKey: (row: T) => string;
  sort?: { by: string; down: boolean };
  details?: Details<T>;
}

const compare = (a: string | number, b: string | number): number => (typeof a === "string" ? a.localeCompare(String(b)) : a - Number(b));

/**
 * A real table; below 782px CSS stacks each row, hides the head and shows a list to sort by instead. The roles are spelled out because `display: block` would otherwise
 * take them away. The first column names the row.
 */
export function DataTable<T>({ caption, hideCaption, columns, rows, rowKey, sort, details }: Props<T>) {
  const [order, setOrder] = useState(sort ?? null);
  const [open, setOpen] = useState<string[]>([]);
  const id = useId();

  const value = columns.find((column) => column.id === order?.by)?.value;
  const sorted = value ? [...rows].sort((a, b) => compare(value(a), value(b)) * (order?.down ? -1 : 1)) : rows;
  const sortBy = (column: Column<T>) => setOrder({ by: column.id, down: order?.by === column.id ? !order.down : column.numeric === true });
  const toggle = (key: string) => setOpen(open.includes(key) ? open.filter((other) => other !== key) : [...open, key]);

  const sortable = columns.filter((column) => column.value);
  return (
    <>
      {sortable.length > 0 && rows.length > 1 && (
        <div className="cw-sort">
          <label htmlFor={`${id}-sort`}>{__("Sort by", "crawlward")}</label>
          <select id={`${id}-sort`} value={order?.by ?? ""} onChange={(event) => sortBy(columns.find((column) => column.id === event.target.value)!)}>
            {!order && <option value="">{__("Usual order", "crawlward")}</option>}
            {sortable.map((column) => (
              <option key={column.id} value={column.id}>
                {column.label}
              </option>
            ))}
          </select>
          {order && (
            <button type="button" className="button" aria-label={__("Reverse the order", "crawlward")} onClick={() => setOrder({ ...order, down: !order.down })}>
              <span aria-hidden="true">{order.down ? "↓" : "↑"}</span>
            </button>
          )}
        </div>
      )}
      <table className="cw-table" role="table">
        <caption className={hideCaption ? "screen-reader-text" : undefined}>{caption}</caption>
        <thead role="rowgroup">
          <tr role="row">
            {columns.map((column) => {
              const active = order?.by === column.id;
              const label = column.hideLabel ? <span className="screen-reader-text">{column.label}</span> : column.label;
              return (
                <th
                  key={column.id}
                  scope="col"
                  role="columnheader"
                  className={column.numeric ? "is-number" : undefined}
                  aria-sort={column.value ? (active ? (order.down ? "descending" : "ascending") : "none") : undefined}
                >
                  {column.value ? (
                    <button type="button" onClick={() => sortBy(column)}>
                      {label}
                      <span aria-hidden="true">{active ? (order.down ? " ↓" : " ↑") : ""}</span>
                    </button>
                  ) : (
                    label
                  )}
                </th>
              );
            })}
          </tr>
        </thead>
        {sorted.map((row) => {
          const key = rowKey(row);
          const shown = open.includes(key);
          const panel = `${id}-${key}`;
          const button = (text: ReactNode, className: string) => (
            <button type="button" className={className} aria-expanded={shown} aria-controls={shown ? panel : undefined} onClick={() => toggle(key)}>
              {text}
            </button>
          );
          return (
            <tbody key={key} role="rowgroup">
              <tr role="row">
                {columns.map((column, i) => {
                  const content = column.render(row);
                  if (i > 0) {
                    return (
                      <td key={column.id} role="cell" className={column.numeric ? "is-number" : undefined} data-label={column.hideLabel ? undefined : column.label}>
                        {content}
                      </td>
                    );
                  }
                  return (
                    <th key={column.id} scope="row" role="rowheader">
                      {details && !details.label ? button(content, "cw-toggle") : content}
                      {details?.label && button(details.label, "cw-toggle is-small")}
                    </th>
                  );
                })}
              </tr>
              {details && shown && (
                <tr role="row" id={panel} className="cw-details">
                  <td role="cell" colSpan={columns.length}>
                    {details.render(row)}
                  </td>
                </tr>
              )}
            </tbody>
          );
        })}
      </table>
    </>
  );
}
