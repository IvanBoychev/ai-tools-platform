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

/** A status as the API returns it: `value` for logic, `label` (Bulgarian) for display. */
export type ToolStatus = { value: ToolStatusValue; label: string };

/**
 * The ratings of a tool (RatingSummaryResource). `average` is null with no ratings (one decimal
 * otherwise); `mine` is the caller's own rating, or null.
 */
export type RatingSummary = {
  average: number | null;
  count: number;
  mine: number | null;
};

/** One comment (ToolCommentResource). `body` is plain text: render it as a text node, never as HTML or Markdown. */
export type ToolComment = {
  id: number;
  body: string;
  /** Null once the author's account is removed. */
  author: { id: number; name: string } | null;
  created_at: string;
  updated_at: string;
  /** The text changed after the comment was written. */
  edited: boolean;
  /** Computed by the backend policy; the UI only uses it to show buttons. */
  can: { update: boolean; delete: boolean };
};

/** ToolListResource: a card in GET /api/tools. */
export type ToolListItem = {
  id: number;
  name: string;
  description: string;
  /** Null for a tool that is not approved (its ratings are kept but not shown). */
  rating: RatingSummary | null;
  /** First screenshot only, or null. */
  image: ToolImage | null;
  categories: Category[];
  roles: RoleOption[];
  created_at: string;
  /**
   * Review details: only present for the tool's author and the owner (the keys are missing
   * for everyone else).
   */
  status?: ToolStatus;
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
  can: { update: boolean; delete: boolean; review: boolean };
  updated_at: string;
};

/** AdminToolResource: a row of GET /api/admin/tools and the answer of approve/reject. */
export type AdminTool = {
  id: number;
  name: string;
  url: string;
  status: ToolStatus;
  rejection_reason: string | null;
  reviewed_at: string | null;
  reviewer: { id: number; name: string } | null;
  /** Null once the author's account is removed. */
  creator: { id: number; name: string; role: RoleOption } | null;
  categories: Category[];
  created_at: string;
  /**
   * The version of the tool's content. Approve and reject send it back; the API answers 409
   * if the tool was edited since (a review itself does not change it).
   */
  updated_at: string;
};

/** `GET /api/admin/stats`: tool counts per status. */
export type AdminStats = { tools: Record<ToolStatusValue, number> };

/** `GET`/`PUT /api/admin/settings`. */
export type TwoFactorPolicyValue = "owner" | "all";
export type AdminSettings = {
  two_factor_policy: { value: TwoFactorPolicyValue; label: string };
};

/** One row of GET /api/admin/audit-logs (AuditLogResource). */
export type AuditLogEntry = {
  id: number;
  /** A value of `App\Enums\AuditAction`, e.g. `tool.approved`. */
  action: string;
  /** Null for events without a user (failed login) or once the account is removed. */
  user: { id: number; name: string } | null;
  /** Null for events without an object; `label` is the name written at the time. */
  subject: { type: string; id: number | null; label: string | null } | null;
  /** Names and statuses only. Shape depends on the action, may be null: read it with `auditDetails`. */
  metadata: Record<string, unknown> | null;
  ip: string | null;
  user_agent: string | null;
  created_at: string;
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
