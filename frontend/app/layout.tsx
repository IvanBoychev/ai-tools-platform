import type { Metadata } from "next";
import { IBM_Plex_Sans } from "next/font/google";
import "./globals.css";
import AuthProvider from "./auth-provider";
import Header from "./ui/header";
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
            <Header />
            <main className="mx-auto flex w-full max-w-5xl flex-1 flex-col px-4 py-8">
              {children}
            </main>
          </AuthProvider>
          {/* In the root layout so toasts survive client navigation. */}
          <Toaster />
        </ThemeProvider>
      </body>
    </html>
  );
}
