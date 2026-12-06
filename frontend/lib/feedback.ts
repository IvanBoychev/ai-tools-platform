// Texts and formats of ratings and comments (UI text is Bulgarian). Pure functions: nothing here reads
// the clock or the DOM, so they are easy to check and safe to call while rendering.

import type { RatingSummary } from "@/lib/types";

export const MAX_RATING = 5;
export const COMMENT_MAX_LENGTH = 1000;

const numberFormat = new Intl.NumberFormat("bg", {
  minimumFractionDigits: 1,
  maximumFractionDigits: 1,
});
const plurals = new Intl.PluralRules("bg");

/** `4,3`: one decimal, the Bulgarian decimal comma. */
export function formatAverage(average: number): string {
  return numberFormat.format(average);
}

/** `1 оценка` / `12 оценки` (Intl.PluralRules: `one` or `other`). */
export function ratingsCount(count: number): string {
  return plurals.select(count) === "one"
    ? `${count} оценка`
    : `${count} оценки`;
}

/** `4,3 от 5 · 12 оценки`, or `Още няма оценки`. */
export function summaryText(rating: RatingSummary): string {
  if (rating.count === 0 || rating.average === null) {
    return "Още няма оценки";
  }
  return `${formatAverage(rating.average)} от ${MAX_RATING} · ${ratingsCount(rating.count)}`;
}

/** The sentence a screen reader gets for the short `4,3 (12)` on a card. */
export function ratingSpokenText(rating: RatingSummary): string | null {
  if (rating.count === 0 || rating.average === null) {
    return null;
  }
  return `Средна оценка ${formatAverage(rating.average)} от ${MAX_RATING}, ${ratingsCount(rating.count)}`;
}

/** The name of one star option: `1 звезда от 5`, `3 звезди от 5`. */
export function starLabel(stars: number): string {
  return `${stars} ${stars === 1 ? "звезда" : "звезди"} от ${MAX_RATING}`;
}

const relative = new Intl.RelativeTimeFormat("bg", {
  numeric: "auto",
  style: "short",
});

const MINUTE = 60;
const HOUR = 60 * MINUTE;
const DAY = 24 * HOUR;
const WEEK = 7 * DAY;

/** `5.12.2026 г.` (the browser's time zone). */
export function formatDate(value: string): string {
  return new Date(value).toLocaleDateString("bg-BG");
}

/** `5.12.2026 г., 18:29 ч.`: the exact moment, for `title` and `<time>`. */
export function formatMoment(value: string): string {
  return new Date(value).toLocaleString("bg-BG", {
    dateStyle: "short",
    timeStyle: "short",
  });
}

/**
 * `преди 5 мин.`, `преди 2 ч.`, `вчера`, `преди 3 седм.`; older than four weeks it is the date. The
 * moment of "now" comes in as an argument (milliseconds), so the same input always gives the same text.
 * A date a little in the future (a clock that runs fast) counts as "just now".
 */
export function relativeTime(value: string, nowMs: number): string {
  const seconds = Math.min(0, (new Date(value).getTime() - nowMs) / 1000);

  if (seconds > -45) {
    return "току-що";
  }
  const age = -seconds;
  if (age < HOUR) {
    return relative.format(-Math.round(age / MINUTE), "minute");
  }
  if (age < DAY) {
    return relative.format(-Math.round(age / HOUR), "hour");
  }
  if (age < WEEK) {
    return relative.format(-Math.round(age / DAY), "day");
  }
  if (age < 4 * WEEK) {
    return relative.format(-Math.round(age / WEEK), "week");
  }
  return formatDate(value);
}

/** The first error text of a field in a 422 body, if any. */
export function firstError(
  errors: Record<string, string[]>,
  ...fields: string[]
): string | null {
  for (const field of fields) {
    const text = errors[field]?.[0];
    if (text) {
      return text;
    }
  }
  return null;
}
