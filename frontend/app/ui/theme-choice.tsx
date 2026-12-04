"use client";

import { useTheme } from "next-themes";
import { useSyncExternalStore } from "react";

import {
  DropdownMenuLabel,
  DropdownMenuRadioGroup,
  DropdownMenuRadioItem,
} from "@/components/ui/dropdown-menu";

const THEME_OPTIONS = [
  { value: "system", label: "Системна" },
  { value: "light", label: "Светла" },
  { value: "dark", label: "Тъмна" },
] as const;

const noopSubscribe = () => () => {};

/** false on the server and during hydration, true afterwards (same idea as clock.tsx). */
function useMounted(): boolean {
  return useSyncExternalStore(
    noopSubscribe,
    () => true,
    () => false,
  );
}

/**
 * next-themes does not know the theme on the server or before mount
 * (`theme` is undefined). Until mounted we show nothing as selected, so the
 * server and the first client render are identical (no hydration mismatch).
 */
function useThemeValue() {
  const { theme, setTheme } = useTheme();
  const mounted = useMounted();
  return { value: mounted ? (theme ?? "system") : "", setTheme };
}

/** For the user menu (Radix radio items only work inside a menu). */
export function ThemeMenuItems() {
  const { value, setTheme } = useThemeValue();

  return (
    <>
      <DropdownMenuLabel>Тема</DropdownMenuLabel>
      <DropdownMenuRadioGroup value={value} onValueChange={setTheme}>
        {THEME_OPTIONS.map((option) => (
          <DropdownMenuRadioItem key={option.value} value={option.value}>
            {option.label}
          </DropdownMenuRadioItem>
        ))}
      </DropdownMenuRadioGroup>
    </>
  );
}

/** For the mobile sheet: native radios, keyboard and screen reader friendly. */
export function ThemeFieldset() {
  const { value, setTheme } = useThemeValue();

  return (
    <fieldset className="flex flex-col">
      <legend className="px-4 py-2 text-helper text-text-secondary">
        Тема
      </legend>
      {THEME_OPTIONS.map((option) => (
        <label
          key={option.value}
          className="flex min-h-10 items-center gap-3 px-4 text-body-compact text-text-primary hover:bg-layer-hover has-focus-visible:outline-2 has-focus-visible:-outline-offset-2 has-focus-visible:outline-focus"
        >
          <input
            type="radio"
            name="theme"
            value={option.value}
            checked={value === option.value}
            onChange={() => setTheme(option.value)}
            className="size-4 accent-interactive"
          />
          {option.label}
        </label>
      ))}
    </fieldset>
  );
}
