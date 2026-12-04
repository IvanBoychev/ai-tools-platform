"use client";

import { PlusIcon } from "lucide-react";
import { useRef, useState } from "react";
import { toast } from "sonner";

import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogClose,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  DialogTrigger,
} from "@/components/ui/dialog";
import { Field, Input } from "@/components/ui/field";
import {
  api,
  ApiError,
  UnauthenticatedError,
  ValidationError,
} from "@/lib/api";
import type { Category } from "@/lib/types";

import { InlineError } from "../status-views";
import { MAX_CATEGORY_LENGTH } from "./validation";

type Props = {
  disabled: boolean;
  /** The category was created: the form adds it to its list and selects it. */
  onCreated: (category: Category) => void;
  /** 401 while creating: the session is gone. */
  onUnauthenticated: () => void;
};

/** „Нова категория“: a ghost button that opens a dialog with one field. */
export default function NewCategoryDialog({
  disabled,
  onCreated,
  onUnauthenticated,
}: Props) {
  const [open, setOpen] = useState(false);
  const [name, setName] = useState("");
  const [fieldError, setFieldError] = useState<string | null>(null);
  const [formError, setFormError] = useState<string | null>(null);
  const [creating, setCreating] = useState(false);
  // Blocks a second submit in the same tick, before `creating` re-renders.
  const submitting = useRef(false);

  function handleOpenChange(next: boolean) {
    if (creating) {
      return;
    }
    // Cache Components keeps this page alive: every opening starts clean.
    setName("");
    setFieldError(null);
    setFormError(null);
    setOpen(next);
  }

  async function handleSubmit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    // The dialog is rendered in a portal, but React events still bubble to the
    // tool form around the button: without this the whole tool would submit.
    event.stopPropagation();
    if (submitting.current) {
      return;
    }

    const trimmed = name.trim();
    if (trimmed === "") {
      setFieldError("Въведи име на категорията.");
      return;
    }

    submitting.current = true;
    setCreating(true);
    setFieldError(null);
    setFormError(null);
    try {
      const category = await api.post<Category>("/api/categories", {
        name: trimmed,
      });
      onCreated(category);
      toast.success("Категорията е добавена.");
      setName("");
      setOpen(false);
    } catch (caught) {
      if (caught instanceof UnauthenticatedError) {
        onUnauthenticated();
      } else if (caught instanceof ValidationError) {
        setFieldError(caught.errors.name?.[0] ?? caught.message);
      } else if (caught instanceof ApiError) {
        setFormError("Възникна грешка. Опитай отново.");
      } else {
        setFormError("Няма връзка със сървъра.");
      }
    } finally {
      submitting.current = false;
      setCreating(false);
    }
  }

  return (
    <Dialog open={open} onOpenChange={handleOpenChange}>
      <DialogTrigger asChild>
        <Button variant="ghost" disabled={disabled} className="self-start">
          Нова категория
          <PlusIcon aria-hidden />
        </Button>
      </DialogTrigger>
      <DialogContent>
        <form onSubmit={handleSubmit} noValidate className="grid gap-4">
          <DialogHeader>
            <DialogTitle>Нова категория</DialogTitle>
            <DialogDescription>
              Категорията ще бъде избрана за този инструмент.
            </DialogDescription>
          </DialogHeader>
          {formError && <InlineError>{formError}</InlineError>}
          <Field label="Име на категорията" error={fieldError}>
            <Input
              type="text"
              value={name}
              onChange={(event) => {
                setName(event.target.value);
                setFieldError(null);
              }}
              maxLength={MAX_CATEGORY_LENGTH}
              disabled={creating}
            />
          </Field>
          <DialogFooter>
            <DialogClose asChild>
              <Button variant="secondary" disabled={creating}>
                Отказ
              </Button>
            </DialogClose>
            <Button type="submit" disabled={creating}>
              {creating ? "Добавяне…" : "Добави категория"}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}
