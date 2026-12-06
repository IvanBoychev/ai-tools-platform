"use client";

import { StarIcon } from "lucide-react";
import { useEffect, useId, useRef, useState } from "react";
import { toast } from "sonner";

import { useAuth } from "@/app/auth-provider";
import { Button } from "@/components/ui/button";
import { api } from "@/lib/api";
import { MAX_RATING, starLabel, summaryText } from "@/lib/feedback";
import type { RatingSummary } from "@/lib/types";
import { cn } from "@/lib/utils";

import { InlineError } from "../../status-views";
import { classifyFeedbackError } from "./errors";

const STARS = Array.from({ length: MAX_RATING }, (_, index) => index + 1);

/**
 * The average of a tool and the viewer's own rating.
 *
 * The input is a native radio group drawn as stars (Carbon has no rating component): the browser
 * gives one tab stop, arrow keys that move AND select, and the radio semantics. Each radio is hidden
 * visually (`sr-only`) inside a 40 px label that shows the star; the name of each option is
 * „3 звезди от 5“. Selected = filled star AND the text „Твоята оценка: 3 от 5“ (never colour or fill
 * alone). It saves on every selection; while a request runs only the NEWEST choice waits, so
 * arrowing from 1 to 5 sends at most two requests and the last choice always wins.
 *
 * For the tool's author there is no widget (the API refuses it with 403 anyway).
 */
export default function RatingPanel({
  toolId,
  initial,
  isAuthor,
}: {
  toolId: number;
  initial: RatingSummary;
  isAuthor: boolean;
}) {
  const { refresh } = useAuth();
  const groupName = useId();
  const stateId = useId();
  const [summary, setSummary] = useState(initial);
  // What the stars show while a save is on its way (the newest choice); null = use the server value.
  const [optimistic, setOptimistic] = useState<number | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const running = useRef(false);
  const queued = useRef<number | null>(null);
  const firstStar = useRef<HTMLInputElement>(null);

  // Cache Components keeps a visited page alive (hidden) with its state: an error belongs to the visit
  // that caused it. (A choice that is still being saved is the user's, and is finished.)
  useEffect(() => {
    return () => {
      setError(null);
    };
  }, []);

  const displayed = optimistic ?? summary.mine;

  function fail(caught: unknown) {
    const failure = classifyFeedbackError(caught, "rating");
    switch (failure.kind) {
      case "silent":
        return;
      case "unauthenticated":
        void refresh();
        return;
      case "gone":
        setError("Инструментът вече не е достъпен.");
        return;
      default:
        setError(failure.text);
    }
  }

  async function save(value: number) {
    setError(null);
    setOptimistic(value);
    if (running.current) {
      queued.current = value;
      return;
    }
    running.current = true;
    setBusy(true);
    try {
      let next: number | null = value;
      while (next !== null) {
        const result: RatingSummary = await api.put<RatingSummary>(
          `/api/tools/${toolId}/rating`,
          { rating: next },
        );
        setSummary(result);
        // Something newer was chosen while this request ran: send only that one.
        next =
          queued.current !== null && queued.current !== result.mine
            ? queued.current
            : null;
        queued.current = null;
      }
      toast.success("Оценката е запазена.");
    } catch (caught) {
      queued.current = null;
      fail(caught);
    } finally {
      setOptimistic(null); // from here on the stars show what the server has
      running.current = false;
      setBusy(false);
    }
  }

  async function remove() {
    if (running.current) {
      return;
    }
    running.current = true;
    setBusy(true);
    setError(null);
    try {
      const result = await api.delete<RatingSummary | null>(
        `/api/tools/${toolId}/rating`,
      );
      if (result) {
        setSummary(result);
      } else {
        setSummary((previous) => ({ ...previous, mine: null }));
      }
      toast.success("Оценката е премахната.");
      // The button disappears with the rating: keep the keyboard user inside the group.
      firstStar.current?.focus();
    } catch (caught) {
      fail(caught);
    } finally {
      running.current = false;
      setBusy(false);
    }
  }

  return (
    <div className="flex flex-col gap-4">
      <p data-testid="rating-summary" className="text-body text-text-secondary">
        {summaryText(summary)}
      </p>

      {isAuthor ? (
        <p className="text-body-compact text-text-secondary">
          Не можеш да оценяваш собствения си инструмент.
        </p>
      ) : (
        <fieldset aria-describedby={stateId} className="flex flex-col gap-2">
          <legend className="mb-2 text-body-compact text-text-secondary">
            Твоята оценка
          </legend>
          <div className="flex flex-wrap items-center gap-2">
            <div className="flex">
              {STARS.map((star) => (
                <label
                  key={star}
                  className="focus-ring-within flex size-10 cursor-pointer items-center justify-center text-text-primary transition-colors duration-110 ease-productive hover:bg-layer-hover"
                >
                  <input
                    ref={star === 1 ? firstStar : undefined}
                    type="radio"
                    name={groupName}
                    value={star}
                    checked={displayed === star}
                    onChange={() => void save(star)}
                    className="sr-only"
                  />
                  <span className="sr-only">{starLabel(star)}</span>
                  <StarIcon
                    aria-hidden
                    className={cn(
                      "size-6",
                      displayed !== null && star <= displayed && "fill-current",
                    )}
                  />
                </label>
              ))}
            </div>
            {summary.mine !== null && (
              <Button variant="ghost" disabled={busy} onClick={() => void remove()}>
                Премахни оценката
              </Button>
            )}
          </div>
          <p id={stateId} className="text-helper text-text-secondary">
            {displayed === null
              ? "Без оценка"
              : `Твоята оценка: ${displayed} от ${MAX_RATING}`}
          </p>
        </fieldset>
      )}

      {error && <InlineError>{error}</InlineError>}
    </div>
  );
}
