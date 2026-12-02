// Shapes of the JSON returned by the Laravel API.

export type RoleValue =
  | "owner"
  | "backend"
  | "frontend"
  | "pm"
  | "qa"
  | "designer";

/** GET /api/user (Laravel UserResource). */
export type User = {
  id: number;
  name: string;
  email: string;
  role: {
    value: RoleValue;
    label: string;
  };
};
