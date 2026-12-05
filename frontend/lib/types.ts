// Shapes of the JSON returned by the Laravel API.

export type RoleValue =
  | "owner"
  | "backend"
  | "frontend"
  | "pm"
  | "qa"
  | "designer";

/** A role as the API returns it (RoleResource, GET /api/roles). */
export type RoleOption = {
  value: RoleValue;
  label: string;
};

/** GET /api/user and each item of GET /api/users (Laravel UserResource). */
export type User = {
  id: number;
  name: string;
  email: string;
  role: RoleOption;
  /** A confirmed 2FA exists (a started but unconfirmed setup does not count). */
  two_factor_enabled: boolean;
  /** The user must have 2FA (the owner always, everyone under the `all` policy). */
  two_factor_required: boolean;
};

/** `POST /login`: `two_factor: true` means the password was right and a code is still needed. */
export type LoginResponse = { two_factor: boolean };

/** `GET /user/two-factor-qr-code` (Fortify). `svg` is a complete <svg> document. */
export type TwoFactorQrCode = { svg: string; url: string };

/** `GET /user/two-factor-secret-key` (Fortify): the base32 key for manual entry. */
export type TwoFactorSecretKey = { secretKey: string };

/** CategoryResource. `tools_count` is only present on GET /api/categories. */
export type Category = {
  id: number;
  name: string;
  slug: string;
  tools_count?: number;
};

/** TagResource. */
export type Tag = {
  id: number;
  name: string;
  slug: string;
};

/** ToolImageResource. `url` is absolute. */
export type ToolImage = {
  id: number;
  url: string;
  original_name: string;
  size: number;
};

/** Review state of a tool (`App\Enums\ToolStatus`). */
export type ToolStatusValue = "pending" | "approved" | "rejected";

/** ToolListResource: a card in GET /api/tools. */
export type ToolListItem = {
  id: number;
  name: string;
  description: string;
  /** First screenshot only, or null. */
  image: ToolImage | null;
  categories: Category[];
  roles: RoleOption[];
  created_at: string;
  /**
   * Review details: only present for the tool's author and the owner (the keys are missing
   * for everyone else). The UI for them comes in Day 4 Stage 4.
   */
  status?: { value: ToolStatusValue; label: string };
  rejection_reason?: string | null;
  reviewed_at?: string | null;
};

/** ToolResource: GET /api/tools/{id} and write responses. */
export type Tool = ToolListItem & {
  url: string;
  documentation_url: string | null;
  /** Markdown. */
  usage: string;
  /** Markdown. */
  examples: string | null;
  /** Null once the creator's account is removed. */
  creator: { id: number; name: string } | null;
  tags: Tag[];
  images: ToolImage[];
  /** Computed by the backend policy; the UI only uses it to show buttons. */
  can: { update: boolean; delete: boolean };
  updated_at: string;
};

/** Laravel's paginator JSON (the one accepted exception to the flat format). */
export type Paginated<T> = {
  data: T[];
  links: {
    first: string | null;
    last: string | null;
    prev: string | null;
    next: string | null;
  };
  meta: {
    current_page: number;
    from: number | null;
    last_page: number;
    per_page: number;
    to: number | null;
    total: number;
  };
};
