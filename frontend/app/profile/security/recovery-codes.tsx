"use client";

import { useEffect, useRef, useState } from "react";
import { toast } from "sonner";

import { Button } from "@/components/ui/button";
import { Tile } from "@/components/ui/tile";

const FILE_NAME = "ai-instrumenti-kodove-za-vazstanovyavane.txt";

function fileText(codes: string[]): string {
  return [
    "Кодове за възстановяване - AI инструменти",
    "Всеки код може да се използва само веднъж.",
    "Пази ги на сигурно място.",
    "",
    ...codes,
    "",
  ].join("\n");
}

/**
 * The recovery codes, shown right after they were made (setup or „Нови кодове“): the user must
 * copy or download them and tick „Записах ги“ before „Готово“ works. They are not stored anywhere
 * on the page afterwards: the parent drops them when „Готово“ is pressed.
 */
export default function RecoveryCodes({
  codes,
  title,
  onDone,
}: {
  codes: string[];
  title: string;
  onDone: () => void;
}) {
  const [saved, setSaved] = useState(false);
  const headingRef = useRef<HTMLHeadingElement>(null);

  // The button that opened this view is gone: move the focus to the new content.
  useEffect(() => {
    headingRef.current?.focus();
  }, []);

  async function copy() {
    try {
      await navigator.clipboard.writeText(codes.join("\n"));
      toast.success("Кодовете са копирани.");
    } catch {
      // It carries an instruction, so it stays until the user closes it (Carbon audit S2).
      toast.error("Копирането не успя. Маркирай кодовете и ги копирай ръчно.", {
        duration: Infinity,
      });
    }
  }

  function download() {
    const url = URL.createObjectURL(
      new Blob([fileText(codes)], { type: "text/plain;charset=utf-8" }),
    );
    const link = document.createElement("a");
    link.href = url;
    link.download = FILE_NAME;
    link.click();
    URL.revokeObjectURL(url);
  }

  return (
    <div className="flex flex-col gap-6">
      <div className="flex flex-col gap-2">
        <h2
          ref={headingRef}
          tabIndex={-1}
          className="text-heading-02 text-text-primary outline-none"
        >
          {title}
        </h2>
        <p className="text-body-compact text-text-secondary">
          Ако изгубиш телефона си, с един от тези кодове можеш да влезеш. Всеки
          код работи само веднъж. Показват се само сега, затова ги запази на
          сигурно място.
        </p>
      </div>

      {/* Sits inside the security tile (`layer`), so it takes the next step: `layer-2`. */}
      <Tile className="bg-layer-2 p-6">
        <ul
          aria-label="Кодове за възстановяване"
          className="grid gap-x-8 gap-y-2 font-mono text-body sm:grid-cols-2"
        >
          {codes.map((code) => (
            <li key={code}>{code}</li>
          ))}
        </ul>
      </Tile>

      <div className="flex flex-wrap gap-2">
        <Button variant="secondary" onClick={() => void copy()}>
          Копирай
        </Button>
        <Button variant="secondary" onClick={download}>
          Изтегли .txt
        </Button>
      </div>

      <div className="flex flex-col items-start gap-4">
        <label className="flex items-center gap-2 text-body-compact text-text-primary">
          <input
            type="checkbox"
            checked={saved}
            onChange={(event) => setSaved(event.target.checked)}
            className="focus-ring size-4 accent-interactive"
          />
          Записах ги
        </label>
        <Button size="lg" disabled={!saved} onClick={onDone}>
          Готово
        </Button>
      </div>
    </div>
  );
}
