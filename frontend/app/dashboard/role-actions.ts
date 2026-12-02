import type { RoleValue } from "@/lib/types";

/** A dashboard button. All of them are placeholders for later days. */
export type DashboardAction = {
  label: string;
};

const COMMON_ACTIONS: DashboardAction[] = [
  { label: "Разгледай AI инструменти" },
  { label: "Добави инструмент" },
];

// `satisfies` makes TypeScript fail if a role is added to RoleValue
// and forgotten here.
export const ROLE_ACTIONS = {
  owner: [...COMMON_ACTIONS, { label: "Управление на потребители" }],
  backend: COMMON_ACTIONS,
  frontend: COMMON_ACTIONS,
  pm: COMMON_ACTIONS,
  qa: COMMON_ACTIONS,
  designer: COMMON_ACTIONS,
} satisfies Record<RoleValue, DashboardAction[]>;
