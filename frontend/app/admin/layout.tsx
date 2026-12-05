import { Suspense } from "react";

import AdminNav, { AdminNavView } from "./admin-nav";

/** Shared frame of /admin/*: the sub-navigation above the page. */
export default function AdminLayout({
  children,
}: {
  children: React.ReactNode;
}) {
  return (
    <div className="flex flex-col gap-8">
      <Suspense fallback={<AdminNavView pathname={null} />}>
        <AdminNav />
      </Suspense>
      {children}
    </div>
  );
}
