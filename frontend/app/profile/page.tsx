import type { Metadata } from "next";
import { Suspense } from "react";

import { Loading } from "../tools/status-views";
import ProfileView from "./profile-view";

export const metadata: Metadata = {
  title: "Профил | AI инструменти",
};

// ProfileView reads the query string (useSearchParams), which needs a
// Suspense boundary under cacheComponents.
export default function ProfilePage() {
  return (
    <Suspense fallback={<Loading />}>
      <ProfileView />
    </Suspense>
  );
}
