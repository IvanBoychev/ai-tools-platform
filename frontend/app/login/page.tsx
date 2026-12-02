import type { Metadata } from "next";

import LoginForm from "./login-form";

// Only Server Components can export metadata, so the interactive form lives
// in its own Client Component (login-form.tsx).
export const metadata: Metadata = {
  title: "Вход | AI инструменти",
};

export default function LoginPage() {
  return (
    <div className="mx-auto flex w-full max-w-sm flex-col gap-6">
      <h1 className="text-2xl font-semibold tracking-tight">Вход</h1>
      <LoginForm />
    </div>
  );
}
