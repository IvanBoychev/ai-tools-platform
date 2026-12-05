"use client";

import { useRouter } from "next/navigation";
import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useState,
} from "react";

import { api, configureApiHandlers, UnauthenticatedError } from "@/lib/api";
import { TWO_FACTOR_SETUP_URL } from "@/lib/two-factor";
import type { User } from "@/lib/types";

type AuthStatus = "loading" | "authenticated" | "guest";

type AuthContextValue = {
  status: AuthStatus;
  user: User | null;
  /**
   * Re-reads the current user from the backend (call after a successful login or a change of
   * the 2FA state) and returns it, or null when nobody is logged in.
   */
  refresh: () => Promise<User | null>;
  /** Ends the session on the backend and sends the visitor to /login. */
  logout: () => Promise<void>;
};

const AuthContext = createContext<AuthContextValue | null>(null);

/** Returns the logged-in user, or null on 401. Other errors are thrown. */
async function fetchCurrentUser(): Promise<User | null> {
  try {
    // The API returns flat JSON (UserResource::$wrap = null), no "data" key.
    return await api.get<User>("/api/user");
  } catch (error) {
    if (error instanceof UnauthenticatedError) {
      return null;
    }
    throw error;
  }
}

/**
 * Keeps the logged-in user in memory only (never localStorage): the session
 * itself lives in Laravel's HttpOnly cookie. This is for UX; the backend is
 * the real security boundary.
 */
export default function AuthProvider({
  children,
}: {
  children: React.ReactNode;
}) {
  const router = useRouter();
  const [status, setStatus] = useState<AuthStatus>("loading");
  const [user, setUser] = useState<User | null>(null);

  const applyUser = useCallback((current: User | null) => {
    setUser(current);
    setStatus(current ? "authenticated" : "guest");
  }, []);

  const refresh = useCallback(async () => {
    const current = await fetchCurrentUser();
    applyUser(current);
    return current;
  }, [applyUser]);

  // Global reaction to 403 `two_factor_required` (any request, any page): learn the new 2FA state
  // and send the user to the setup. The route guard does the same before a request is made.
  useEffect(() => {
    return configureApiHandlers({
      onTwoFactorRequired: () => {
        void refresh();
        router.replace(TWO_FACTOR_SETUP_URL);
      },
    });
  }, [refresh, router]);

  const logout = useCallback(async () => {
    await api.post("/logout");
    setUser(null);
    setStatus("guest");
    // A full page load, not `router.push`: with `cacheComponents` the pages the user visited stay
    // mounted (hidden), so the next person to log in on this tab would still have the previous
    // user's /admin and /users data in the DOM and in React state.
    // eslint-disable-next-line @next/next/no-location-assign-relative-destination -- the full load is the point
    window.location.assign("/login");
  }, []);

  // Initial load: who is logged in? `cancelled` avoids updating state after unmount.
  useEffect(() => {
    let cancelled = false;
    fetchCurrentUser()
      .catch(() => null) // Backend unreachable or server error: treat as logged out.
      .then((current) => {
        if (!cancelled) {
          applyUser(current);
        }
      });
    return () => {
      cancelled = true;
    };
  }, [applyUser]);

  const value = useMemo(
    () => ({ status, user, refresh, logout }),
    [status, user, refresh, logout],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth(): AuthContextValue {
  const context = useContext(AuthContext);
  if (!context) {
    throw new Error("useAuth must be used inside <AuthProvider>.");
  }
  return context;
}
