import type { Metadata } from "next";
import { IBM_Plex_Sans } from "next/font/google";
import "./globals.css";
import AuthProvider from "./auth-provider";
import Header from "./ui/header";
import PasswordConfirmHost from "./ui/password-confirm";
import { ThemeProvider } from "@/components/theme-provider";
import { Toaster } from "@/components/ui/sonner";

// The UI is in Bulgarian, so the Cyrillic subset is required. With lang="bg"
// the font's `locl` feature switches to the Bulgarian letter forms.
const plexSans = IBM_Plex_Sans({
  variable: "--font-plex-sans",
  subsets: ["latin", "cyrillic"],
  weight: ["300", "400", "600"],
  display: "swap",
});

export const metadata: Metadata = {
  title: "AI инструменти",
  description: "Вътрешна платформа за споделяне на AI инструменти.",
};

export default function RootLayout({ children }: LayoutProps<"/">) {
  return (
    // suppressHydrationWarning: next-themes sets data-theme on <html> before React hydrates.
    <html
      lang="bg"
      suppressHydrationWarning
      className={`${plexSans.variable} h-full antialiased`}
    >
      <body className="min-h-full flex flex-col">
        <ThemeProvider>
          <AuthProvider>
            <a
              href="#main"
              className="focus-ring bg-layer px-4 py-2 text-body-compact text-link sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50"
            >
              Към съдържанието
            </a>
            <Header />
            <main
              id="main"
              tabIndex={-1}
              className="mx-auto flex w-full max-w-328 flex-1 flex-col px-4 py-8 lg:px-8 outline-none"
            >
              {children}
            </main>
            {/* Answers every 423 (password confirmation) with one shared dialog. */}
            <PasswordConfirmHost />
          </AuthProvider>
          {/* In the root layout so toasts survive client navigation. */}
          <Toaster />
        </ThemeProvider>
      </body>
    </html>
  );
}
