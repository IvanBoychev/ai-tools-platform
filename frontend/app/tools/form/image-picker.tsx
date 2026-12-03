"use client";

import { useEffect, useRef, useState } from "react";

import type { ToolImage } from "@/lib/types";

import { SECONDARY_BUTTON_CLASS } from "./styles";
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
    <div className="flex flex-col gap-3">
      {existing.length > 0 && (
        <ul className="grid gap-3 sm:grid-cols-3">
          {existing.map((image) => {
            const removed = removeIds.includes(image.id);
            return (
              <li key={image.id} className="flex flex-col gap-1">
                <div
                  className={`aspect-video overflow-hidden rounded-md border border-zinc-300 bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-900 ${removed ? "opacity-40" : ""}`}
                >
                  {broken.includes(image.id) ? (
                    <div className="flex h-full items-center justify-center p-2 text-center text-xs text-zinc-500">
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
                      className="h-full w-full object-cover"
                    />
                  )}
                </div>
                <p className="truncate text-xs text-zinc-500">
                  {image.original_name}
                  {removed && " (ще бъде премахната)"}
                </p>
                <button
                  type="button"
                  onClick={() => toggleRemoved(image.id)}
                  disabled={disabled}
                  className={SECONDARY_BUTTON_CLASS}
                >
                  {removed ? "Върни" : "Премахни"}
                </button>
              </li>
            );
          })}
        </ul>
      )}

      {newFiles.length > 0 && (
        <ul className="grid gap-3 sm:grid-cols-3">
          {newFiles.map(({ key, file }, index) => (
            <li key={key} className="flex flex-col gap-1">
              <div
                className={`aspect-video overflow-hidden rounded-md border bg-zinc-100 dark:bg-zinc-900 ${fileErrors?.[index] ? "border-red-500" : "border-zinc-300 dark:border-zinc-700"}`}
              >
                <FilePreview file={file} />
              </div>
              <p className="truncate text-xs text-zinc-500">{file.name}</p>
              {fileErrors?.[index] && (
                <p
                  role="alert"
                  className="text-xs text-red-700 dark:text-red-400"
                >
                  {fileErrors[index]}
                </p>
              )}
              <button
                type="button"
                onClick={() =>
                  onFilesChange(newFiles.filter((item) => item.key !== key))
                }
                disabled={disabled}
                className={SECONDARY_BUTTON_CLASS}
              >
                Премахни
              </button>
            </li>
          ))}
        </ul>
      )}

      <div className="flex flex-col gap-1">
        <label className="text-sm">
          <span className="sr-only">Добави снимки</span>
          <input
            type="file"
            multiple
            accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
            onChange={handlePick}
            disabled={disabled || total >= MAX_IMAGES}
            className="text-sm"
          />
        </label>
        <p className="text-xs text-zinc-500">
          JPG, PNG или WebP, до 5 MB всяка, най-много {MAX_IMAGES} снимки общо
          (сега: {total}).
        </p>
      </div>

      {problems.map((problem) => (
        <p
          key={problem}
          role="alert"
          className="text-sm text-red-700 dark:text-red-400"
        >
          {problem}
        </p>
      ))}
      {error && (
        <p role="alert" className="text-sm text-red-700 dark:text-red-400">
          {error}
        </p>
      )}
    </div>
  );
}
