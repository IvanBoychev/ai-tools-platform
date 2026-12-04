"use client";

import { useEffect, useRef, useState } from "react";

import type { ToolImage } from "@/lib/types";

import { Button } from "@/components/ui/button";
import { FieldError } from "@/components/ui/field";

import { checkImageFile, MAX_IMAGES } from "./validation";

export type NewFile = { key: number; file: File };

let nextFileKey = 0;

/**
 * Preview of a file picked in the browser. The object URL is created in an
 * effect and revoked in its cleanup, so it is freed when the file is removed,
 * the form unmounts, or the page is hidden (Cache Components / Activity runs
 * effect cleanups on hide and the effect again on show).
 */
function FilePreview({ file }: { file: File }) {
  const imageRef = useRef<HTMLImageElement>(null);

  useEffect(() => {
    const url = URL.createObjectURL(file);
    if (imageRef.current) {
      imageRef.current.src = url;
    }
    return () => URL.revokeObjectURL(url);
  }, [file]);

  return (
    // eslint-disable-next-line @next/next/no-img-element
    <img
      ref={imageRef}
      alt={file.name}
      className="h-full w-full object-cover"
    />
  );
}

type Props = {
  existing: ToolImage[];
  removeIds: number[];
  newFiles: NewFile[];
  disabled: boolean;
  /** Section error from the server (`images`, `remove_image_ids`). */
  error?: string;
  /** Server errors of single new files (`images.N`), by index in `newFiles`. */
  fileErrors?: Record<number, string>;
  onRemoveIdsChange: (ids: number[]) => void;
  onFilesChange: (files: NewFile[]) => void;
};

export default function ImagePicker({
  existing,
  removeIds,
  newFiles,
  disabled,
  error,
  fileErrors,
  onRemoveIdsChange,
  onFilesChange,
}: Props) {
  const [problems, setProblems] = useState<string[]>([]);
  // Existing images whose file fails to load (e.g. missing on disk).
  const [broken, setBroken] = useState<number[]>([]);

  const keptCount = existing.length - removeIds.length;
  const total = keptCount + newFiles.length;

  function handlePick(event: React.ChangeEvent<HTMLInputElement>) {
    const picked = Array.from(event.target.files ?? []);
    // Reset so picking the same file again fires `change` again.
    event.target.value = "";

    const accepted: NewFile[] = [];
    const rejected: string[] = [];
    for (const file of picked) {
      const problem = checkImageFile(file);
      if (problem) {
        rejected.push(problem);
      } else if (total + accepted.length >= MAX_IMAGES) {
        rejected.push(
          `„${file.name}“ не е добавен: най-много ${MAX_IMAGES} снимки общо.`,
        );
      } else {
        accepted.push({ key: nextFileKey++, file });
      }
    }

    setProblems(rejected);
    if (accepted.length > 0) {
      onFilesChange([...newFiles, ...accepted]);
    }
  }

  function toggleRemoved(id: number) {
    if (removeIds.includes(id)) {
      if (total >= MAX_IMAGES) {
        setProblems([
          `Не можеш да върнеш снимката: най-много ${MAX_IMAGES} снимки общо.`,
        ]);
        return;
      }
      setProblems([]);
      onRemoveIdsChange(removeIds.filter((removed) => removed !== id));
    } else {
      setProblems([]);
      onRemoveIdsChange([...removeIds, id]);
    }
  }



  return (
    <div className="flex flex-col gap-4">
      {existing.length > 0 && (
        <ul className="grid grid-cols-2 gap-4 sm:grid-cols-3">
          {existing.map((image) => {
            const removed = removeIds.includes(image.id);
            return (
              <li key={image.id} className="flex flex-col gap-2">
                <div
                  className={`aspect-square overflow-hidden border border-border-subtle bg-layer ${removed ? "opacity-40" : ""}`}
                >
                  {broken.includes(image.id) ? (
                    <div className="flex size-full items-center justify-center p-2 text-center text-helper text-text-secondary">
                      Файлът липсва
                    </div>
                  ) : (
                    // eslint-disable-next-line @next/next/no-img-element
                    <img
                      src={image.url}
                      alt={image.original_name}
                      onError={() =>
                        setBroken((ids) =>
                          ids.includes(image.id) ? ids : [...ids, image.id],
                        )
                      }
                      className="size-full object-cover"
                    />
                  )}
                </div>
                <p className="truncate text-helper text-text-secondary">
                  {image.original_name}
                  {removed && " (ще бъде премахната)"}
                </p>
                <Button
                  variant="ghost"
                  onClick={() => toggleRemoved(image.id)}
                  disabled={disabled}
                  aria-label={`${removed ? "Върни" : "Премахни"} ${image.original_name}`}
                >
                  {removed ? "Върни" : "Премахни"}
                </Button>
              </li>
            );
          })}
        </ul>
      )}

      {newFiles.length > 0 && (
        <ul className="grid grid-cols-2 gap-4 sm:grid-cols-3">
          {newFiles.map(({ key, file }, index) => (
            <li key={key} className="flex flex-col gap-2">
              <div
                className={`aspect-square overflow-hidden border border-border-subtle bg-layer ${fileErrors?.[index] ? "outline-2 -outline-offset-2 outline-error" : ""}`}
              >
                <FilePreview file={file} />
              </div>
              <p className="truncate text-helper text-text-secondary">
                {file.name}
              </p>
              {fileErrors?.[index] && (
                <FieldError role="alert">{fileErrors[index]}</FieldError>
              )}
              <Button
                variant="ghost"
                onClick={() =>
                  onFilesChange(newFiles.filter((item) => item.key !== key))
                }
                disabled={disabled}
                aria-label={`Премахни ${file.name}`}
              >
                Премахни
              </Button>
            </li>
          ))}
        </ul>
      )}

      <div className="flex flex-col gap-2">
        <label className="text-body-compact text-text-secondary">
          <span className="sr-only">Добави снимки</span>
          <input
            type="file"
            multiple
            accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
            onChange={handlePick}
            disabled={disabled || total >= MAX_IMAGES}
            className="focus-ring block w-full text-body-compact text-text-primary file:mr-4 file:h-10 file:cursor-pointer file:border-0 file:bg-layer file:px-4 file:text-body-compact file:text-text-primary hover:file:bg-layer-hover disabled:opacity-50"
          />
        </label>
        <p className="text-helper text-text-secondary">
          JPG, PNG или WebP, до 5 MB всяка, най-много {MAX_IMAGES} снимки общо
          (сега: {total}).
        </p>
      </div>

      {problems.map((problem) => (
        <FieldError key={problem} role="alert">
          {problem}
        </FieldError>
      ))}
      {error && <FieldError role="alert">{error}</FieldError>}
    </div>
  );
}