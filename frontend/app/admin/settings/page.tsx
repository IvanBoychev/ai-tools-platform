import type { Metadata } from "next";

import SettingsForm from "./settings-form";

export const metadata: Metadata = {
  title: "Настройки | AI инструменти",
};

export default function SettingsPage() {
  return <SettingsForm />;
}
