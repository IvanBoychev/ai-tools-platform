/**
 * Date formatting for the UI (Bulgarian locale, the browser's time zone).
 *
 * `toLocaleDateString("bg-BG")` gives `5.12.2026 г.` and `toLocaleString` with `dateStyle: "short"` gives
 * `5.12.26 г., 18:29:24` (Chromium); the space before „г.“ is a normal one, so a narrow column could
 * wrap the line between the year and „г.“. `keepYearMark` swaps it for a non-breaking space.
 */

/** Space before „г.“ → no-break space; written as an escape so the character stays visible in the code. */
function keepYearMark(text: string): string {
  return text.replace(/ г\./g, "\u00A0г.");
}

/** `5.12.2026 г.` */
export function formatDate(value: string): string {
  return keepYearMark(new Date(value).toLocaleDateString("bg-BG"));
}

/** `5.12.26 г., 18:29:24` */
export function formatDateTime(value: string): string {
  return keepYearMark(
    new Date(value).toLocaleString("bg-BG", {
      dateStyle: "short",
      timeStyle: "medium",
    }),
  );
}