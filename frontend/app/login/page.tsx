import type { Metadata } from "next";

import { Tile } from "@/components/ui/tile";

import LoginForm from "./login-form";

// Only Server Components can export metadata, so the interactive form lives
// in its own Client Component (login-form.tsx).
export const metadata: Metadata = {
  title: "Вход | AI инструменти",
};

export default function LoginPage() {
  return (
    <div className="flex w-full max-w-100 flex-col gap-6 self-center">
      <div className="flex flex-col gap-2">
        <p className="text-body-compact text-text-secondary">AI инструменти</p>
        <h1 className="text-heading-03 text-text-primary">Вход</h1>
      </div>
      <Tile className="p-8">
        <LoginForm />
      </Tile>
    </div>
  );
}
