import { ClickableTile } from "@/components/ui/tile";
import { RoleTag, Tag } from "@/components/ui/tag";
import type { ToolListItem } from "@/lib/types";

const MAX_ROLE_TAGS = 3;

/** One tool as a clickable tile: the whole tile is the link (no nested interactive elements). */
export default function ToolCard({ tool }: { tool: ToolListItem }) {
  const shownRoles = tool.roles.slice(0, MAX_ROLE_TAGS);
  const hiddenRoles = tool.roles.length - shownRoles.length;

  return (
    <ClickableTile href={`/tools/${tool.id}`} className="flex h-full flex-col gap-2">
      <h3 className="text-heading-01">{tool.name}</h3>
      <p className="line-clamp-2 text-body-compact text-text-secondary">
        {tool.description}
      </p>
      <div className="mt-auto flex flex-col gap-2 pt-2">
        {tool.categories.length > 0 && (
          <p className="text-helper text-text-secondary">
            {tool.categories.map((category) => category.name).join(", ")}
          </p>
        )}
        {tool.roles.length > 0 && (
          <div className="flex flex-wrap gap-1">
            {shownRoles.map((role) => (
              <RoleTag key={role.value} role={role.value}>
                {role.label}
              </RoleTag>
            ))}
            {hiddenRoles > 0 && (
              <Tag>
                <span aria-hidden>+{hiddenRoles}</span>
                <span className="sr-only">още {hiddenRoles} роли</span>
              </Tag>
            )}
          </div>
        )}
      </div>
    </ClickableTile>
  );
}
