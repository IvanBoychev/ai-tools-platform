// What to do with a failed rating or comment request. The code reacts to the status (and the error
// class), never to the message text; the texts here are ours (Bulgarian).

import {
  ApiError,
  PasswordConfirmationCancelledError,
  TooManyRequestsError,
  TwoFactorRequiredError,
  UnauthenticatedError,
  ValidationError,
} from "@/lib/api";

export type FeedbackScope =
  | "rating"
  | "comment-list"
  | "comment-create"
  | "comment-edit"
  | "comment-delete";

export type FeedbackFailure =
  /** Nothing to say: the password dialog was closed, or the global handler is moving the user. */
  | { kind: "silent" }
  /** 401: the session is gone; the caller refreshes the auth state (the guard goes to /login). */
  | { kind: "unauthenticated" }
  /** 404: the comment (or tool) is gone or was hidden meanwhile. */
  | { kind: "gone" }
  /** 422: `fields` are the API's field errors (`body`, `rating`, `tool`), already Bulgarian. */
  | { kind: "invalid"; fields: Record<string, string[]>; text: string }
  | { kind: "message"; text: string };

const TOO_MANY: Record<FeedbackScope, string> = {
  rating: "Твърде много промени на оценката. Опитай пак след минута.",
  "comment-list": "Твърде много опити. Опитай пак след минута.",
  "comment-create": "Твърде много коментари. Опитай пак след минута.",
  "comment-edit": "Твърде много редакции. Опитай пак след минута.",
  "comment-delete": "Твърде много опити. Опитай пак след минута.",
};

export function classifyFeedbackError(
  error: unknown,
  scope: FeedbackScope,
): FeedbackFailure {
  if (
    error instanceof PasswordConfirmationCancelledError ||
    error instanceof TwoFactorRequiredError
  ) {
    return { kind: "silent" };
  }
  if (error instanceof UnauthenticatedError) {
    return { kind: "unauthenticated" };
  }
  if (error instanceof ValidationError) {
    return {
      kind: "invalid",
      fields: error.errors,
      text:
        error.errors.body?.[0] ??
        error.errors.rating?.[0] ??
        error.errors.tool?.[0] ??
        error.message,
    };
  }
  if (error instanceof TooManyRequestsError) {
    return { kind: "message", text: TOO_MANY[scope] };
  }
  if (error instanceof ApiError) {
    if (error.status === 404) {
      return { kind: "gone" };
    }
    if (error.status === 403) {
      return { kind: "message", text: "Нямаш права за това действие." };
    }
    return { kind: "message", text: "Възникна грешка. Опитай отново." };
  }
  return { kind: "message", text: "Няма връзка със сървъра." };
}
