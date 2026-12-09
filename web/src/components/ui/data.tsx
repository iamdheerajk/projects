import type { ComponentProps, ReactNode } from "react";
import { Bell, CircleAlert, Inbox } from "lucide-react";

export function Card({ className = "", ...props }: ComponentProps<"section">) {
  return <section className={`ui-card ${className}`} {...props} />;
}

export function DataTable({
  caption,
  columns,
  rows,
}: {
  caption: string;
  columns: string[];
  rows: { id: string; cells: ReactNode[] }[];
}) {
  return (
    <div
      className="ui-table-scroll"
      tabIndex={0}
      role="region"
      aria-label={caption}
    >
      <table className="ui-table">
        <caption className="sr-only">{caption}</caption>
        <thead>
          <tr>
            {columns.map((column) => (
              <th scope="col" key={column}>
                {column}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {rows.map((row) => (
            <tr key={row.id}>
              {row.cells.map((cell, index) =>
                index === 0 ? (
                  <th key={columns[index]} scope="row">
                    {cell}
                  </th>
                ) : (
                  <td key={columns[index]}>{cell}</td>
                ),
              )}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

export function ProgressBar({
  label,
  value,
}: {
  label: string;
  value: number;
}) {
  const percentage = Number.isFinite(value)
    ? Math.max(0, Math.min(100, value))
    : 0;
  return (
    <div className="ui-progress">
      <div>
        <span>{label}</span>
        <strong>{percentage}%</strong>
      </div>
      <progress aria-label={label} max={100} value={percentage}>
        {percentage}%
      </progress>
    </div>
  );
}

export function Skeleton({ label = "Loading content" }: { label?: string }) {
  return (
    <div className="ui-skeleton" role="status">
      <span className="sr-only">{label}</span>
      <i />
      <i />
      <i />
    </div>
  );
}

export function State({
  title,
  children,
  action,
  error = false,
}: {
  title: string;
  children: ReactNode;
  action?: ReactNode;
  error?: boolean;
}) {
  const Icon = error ? CircleAlert : Inbox;
  return (
    <div className={`ui-state${error ? " ui-state--error" : ""}`}>
      <Icon aria-hidden size={23} />
      <h3>{title}</h3>
      <p>{children}</p>
      {action}
    </div>
  );
}

export function NotificationItem({
  title,
  detail,
  dateTime,
  timeLabel,
  unread = false,
}: {
  title: string;
  detail: string;
  dateTime: string;
  timeLabel: string;
  unread?: boolean;
}) {
  return (
    <article className="ui-notification">
      <span className="ui-icon">
        <Bell size={17} aria-hidden />
      </span>
      <div>
        <strong>{title}</strong>
        {unread && (
          <span className="ui-unread">
            <span className="sr-only">Unread</span>
          </span>
        )}
        <p>{detail}</p>
      </div>
      <time dateTime={dateTime}>{timeLabel}</time>
    </article>
  );
}

export function BarChart({
  title,
  unit,
  values,
}: {
  title: string;
  unit: string;
  values: { label: string; value: number }[];
}) {
  const max = Math.max(1, ...values.map((item) => item.value));
  return (
    <figure className="ui-chart">
      <figcaption>
        {title} <small>{unit}</small>
      </figcaption>
      <ol>
        {values.map((item) => (
          <li key={item.label}>
            <span className="sr-only">
              {item.label}: {item.value} {unit}
            </span>
            <div aria-hidden="true" className="ui-chart-column">
              <span>{item.value}</span>
              <div
                style={{ height: `${(Math.max(0, item.value) / max) * 100}%` }}
              />
            </div>
            <span aria-hidden="true">{item.label}</span>
          </li>
        ))}
      </ol>
    </figure>
  );
}
