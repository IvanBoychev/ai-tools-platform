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

import { api, UnauthenticatedError } from "@/lib/api";
import type { User } from "@/lib/types";

type AuthStatus = "loading" | "authenticated" | "guest";

type AuthContextValue = {
  status: AuthStatus;
  user: User | null;
  /** Re-reads the current user from the backend (call after a successful login). */
  refresh: () => Promise<void>;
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
    applyUser(await fetchCurrentUser());
  }, [applyUser]);

  const logout = useCallback(async () => {
    await api.post("/logout");
    setUser(null);
    setStatus("guest");
    router.push("/login");
  }, [router]);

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
