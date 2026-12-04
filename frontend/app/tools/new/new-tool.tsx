"use client";

import { ArrowLeftIcon } from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";

import { useRequireAuth } from "@/app/use-require-auth";

import { Loading } from "../status-views";
import ToolForm from "../tool-form";

export default function NewTool() {
  const router = useRouter();
  const { status } = useRequireAuth();
  // With Cache Components this page stays alive (hidden) after navigation.
  // A new key mounts a fresh, empty form for the next visit.
  const [formKey, setFormKey] = useState(0);

  if (status !== "authenticated") {
    return <Loading />;
  }

  return (
    <div className="flex flex-col gap-4">
      <Link
        href="/tools"
        className="focus-ring inline-flex items-center gap-2 self-start text-body-compact text-link hover:underline"
      >
        <ArrowLeftIcon aria-hidden className="size-4" />
        Всички инструменти
      </Link>
      <ToolForm
        key={formKey}
        cancelHref="/tools"
        onSaved={(tool) => {
          router.replace(`/tools/${tool.id}`);
          setFormKey((count) => count + 1);
        }}
      />
    </div>
  );
}
