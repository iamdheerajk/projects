import type { ComponentProps } from "react";
import { Search, Upload } from "lucide-react";

export type ButtonVariant = "primary" | "secondary" | "quiet";

export function buttonClass(variant: ButtonVariant = "primary") {
  return `ui-button ui-button--${variant}`;
}

export function Button({
  variant,
  className = "",
  type = "button",
  ...props
}: ComponentProps<"button"> & { variant?: ButtonVariant }) {
  return (
    <button
      type={type}
      className={`${buttonClass(variant)} ${className}`}
      {...props}
    />
  );
}

export function Field({
  label,
  hint,
  error,
  id,
  ...props
}: ComponentProps<"input"> & {
  id: string;
  label: string;
  hint?: string;
  error?: string;
}) {
  const descriptions = [hint && `${id}-hint`, error && `${id}-error`]
    .filter(Boolean)
    .join(" ");
  return (
    <div className="ui-field">
      <label htmlFor={id}>{label}</label>
      <input
        {...props}
        id={id}
        className="ui-input"
        aria-invalid={error ? true : undefined}
        aria-describedby={descriptions || undefined}
      />
      {hint && (
        <p id={`${id}-hint`} className="ui-hint">
          {hint}
        </p>
      )}
      {error && (
        <p id={`${id}-error`} className="ui-field-error">
          {error}
        </p>
      )}
    </div>
  );
}

export function Dropdown({
  label,
  id,
  children,
  ...props
}: ComponentProps<"select"> & {
  id: string;
  label: string;
}) {
  return (
    <div className="ui-field">
      <label htmlFor={id}>{label}</label>
      <select id={id} className="ui-input" {...props}>
        {children}
      </select>
    </div>
  );
}

export function SearchBar({
  label,
  ...props
}: Omit<ComponentProps<"input">, "type"> & { label: string }) {
  return (
    <label className="ui-search">
      <Search size={18} aria-hidden />
      <span className="sr-only">{label}</span>
      <input {...props} type="search" className="ui-input" />
    </label>
  );
}

export function FileUpload({
  label,
  hint,
  id,
  ...props
}: Omit<ComponentProps<"input">, "type"> & {
  id: string;
  label: string;
  hint?: string;
}) {
  return (
    <div className="ui-field ui-upload">
      <label htmlFor={id}>
        <Upload size={17} aria-hidden /> {label}
      </label>
      <input
        id={id}
        type="file"
        className="ui-input"
        aria-describedby={hint ? `${id}-hint` : undefined}
        {...props}
      />
      {hint && (
        <p id={`${id}-hint`} className="ui-hint">
          {hint}
        </p>
      )}
    </div>
  );
}
