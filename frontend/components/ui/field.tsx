import * as React from "react";
import { ChevronDownIcon, CircleAlertIcon } from "lucide-react";

import { cn } from "@/lib/utils";

/*
 * Carbon-style form fields: `field` background, only a 1px bottom border,
 * label above (14 px), helper / error below (12 px). Error state = 2px error
 * outline + error text with an icon (never colour alone).
 *
 * Use <Field label=... error=...><Input /></Field>: Field wires id,
 * htmlFor, aria-describedby and aria-invalid. The inputs also work alone.
 */

const controlClass =
  "focus-ring block w-full border-0 border-b border-border-strong bg-field px-4 text-body-compact text-text-primary placeholder:text-text-secondary disabled:cursor-not-allowed disabled:opacity-50 aria-invalid:outline-2 aria-invalid:-outline-offset-2 aria-invalid:outline-error";

/** `onBackground`: the field sits on the page, not on a layer (needs the lighter/darker fill). */
const onBackgroundClass = "bg-field-on-background";

type ControlProps = { onBackground?: boolean };

function Input({
  className,
  onBackground,
  ...props
}: React.ComponentProps<"input"> & ControlProps) {
  return (
    <input
      data-slot="input"
      className={cn(
        controlClass,
        "h-10",
        onBackground && onBackgroundClass,
        className,
      )}
      {...props}
    />
  );
}

function Textarea({
  className,
  onBackground,
  ...props
}: React.ComponentProps<"textarea"> & ControlProps) {
  return (
    <textarea
      data-slot="textarea"
      className={cn(
        controlClass,
        "min-h-24 py-3",
        onBackground && onBackgroundClass,
        className,
      )}
      {...props}
    />
  );
}

/** Native <select> (best keyboard and mobile behaviour) with our chevron. */
function Select({
  className,
  onBackground,
  children,
  ...props
}: React.ComponentProps<"select"> & ControlProps) {
  return (
    <div className="relative">
      <select
        data-slot="select"
        className={cn(
          controlClass,
          "h-10 appearance-none pr-10",
          onBackground && onBackgroundClass,
          className,
        )}
        {...props}
      >
        {children}
      </select>
      <ChevronDownIcon
        aria-hidden
        className="pointer-events-none absolute top-3 right-4 size-4 text-text-primary"
      />
    </div>
  );
}

function Label({ className, ...props }: React.ComponentProps<"label">) {
  return (
    <label
      data-slot="label"
      className={cn("text-body-compact text-text-secondary", className)}
      {...props}
    />
  );
}

function FieldHelper({ className, ...props }: React.ComponentProps<"p">) {
  return (
    <p
      data-slot="field-helper"
      className={cn("text-helper text-text-secondary", className)}
      {...props}
    />
  );
}

function FieldError({
  className,
  children,
  ...props
}: React.ComponentProps<"p">) {
  return (
    <p
      data-slot="field-error"
      className={cn(
        "flex items-start gap-1 text-helper text-error",
        className,
      )}
      {...props}
    >
      <CircleAlertIcon aria-hidden className="mt-px size-4 shrink-0" />
      <span>{children}</span>
    </p>
  );
}

type FieldProps = {
  label: React.ReactNode;
  helper?: React.ReactNode;
  /** Error message; its presence also sets aria-invalid on the control. */
  error?: React.ReactNode;
  className?: string;
  /** Exactly one control: <Input />, <Textarea /> or <Select />. */
  children: React.ReactElement<{
    id?: string;
    "aria-describedby"?: string;
    "aria-invalid"?: boolean;
  }>;
};

function Field({ label, helper, error, className, children }: FieldProps) {
  const baseId = React.useId();
  const controlId = children.props.id ?? `${baseId}-control`;
  const helperId = `${baseId}-helper`;
  const errorId = `${baseId}-error`;

  const describedBy =
    [error ? errorId : null, helper ? helperId : null]
      .filter(Boolean)
      .join(" ") || undefined;

  return (
    <div data-slot="field" className={cn("flex flex-col gap-2", className)}>
      <Label htmlFor={controlId}>{label}</Label>
      {React.cloneElement(children, {
        id: controlId,
        "aria-describedby": describedBy,
        "aria-invalid": error ? true : undefined,
      })}
      {error ? <FieldError id={errorId}>{error}</FieldError> : null}
      {helper ? <FieldHelper id={helperId}>{helper}</FieldHelper> : null}
    </div>
  );
}

export { Field, FieldError, FieldHelper, Input, Label, Select, Textarea };
