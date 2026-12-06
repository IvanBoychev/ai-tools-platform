import type { Metadata } from "next";
import Link from "next/link";

import { buttonVariants } from "@/components/ui/button";
import { cn } from "@/lib/utils";

// Unknown URLs land here (Next renders the root not-found inside the root layout, so the
// header and the theme stay). Without this file Next shows its English default page.
// A Server Component on purpose: Next ships the root not-found with every page.
export const metadata: Metadata = {
  title: "Страницата не е намерена | AI инструменти",
};

export default function NotFound() {
  return (
    <div className="flex max-w-xl flex-col items-start gap-6">
      <div className="flex flex-col gap-2">
        <h1 className="text-heading-03 text-text-primary">
          Страницата не е намерена
        </h1>
        <p className="text-body text-text-secondary">
          Адресът е грешен или страницата вече не съществува.
        </p>
      </div>
      {/* No primary button: the page has no main action, only a way out. `cn` is what Button
          does too: it lets `border-border-strong` win over the base `border-transparent`. */}
      <Link
        href="/dashboard"
        className={cn(buttonVariants({ variant: "secondary" }))}
      >
        Към таблото
      </Link>
    </div>
  );
}
