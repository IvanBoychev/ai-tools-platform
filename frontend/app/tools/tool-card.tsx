import { ClickableTile } from "@/components/ui/tile";
import { RoleTag, StatusTag, Tag } from "@/components/ui/tag";
import type { ToolListItem } from "@/lib/types";

const MAX_ROLE_TAGS = 3;

/**
 * One tool as a clickable tile: the whole tile is the link (no nested interactive elements).
 * A tool that is not approved shows its review status tag, wherever it is listed (no per-call-site
 * flag: a forgotten one once hid a pending tag). Since Day 5 only /profile lists such tools, because
 * the catalogue is approved-only; an approved tool shows none. The API sends `status` only to the
 * tool's author and the owner. Display only: the API decides who gets the field.
 */
export default function ToolCard({
  tool,
  headingLevel = 3,
}: {
  tool: ToolListItem;
  /** The heading level must follow the page: /tools has h1 → tiles, so it passes 2 (axe `heading-order`). */
  headingLevel?: 2 | 3;
}) {
  const Heading = headingLevel === 2 ? "h2" : "h3";
  const shownRoles = tool.roles.slice(0, MAX_ROLE_TAGS);
  const hiddenRoles = tool.roles.length - shownRoles.length;

  return (
    <ClickableTile href={`/tools/${tool.id}`} className="flex h-full flex-col gap-2">
      <Heading className="text-heading-01">{tool.name}</Heading>
      {tool.status && tool.status.value !== "approved" && (
        <StatusTag status={tool.status.value} className="self-start">
          {tool.status.label}
        </StatusTag>
      )}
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
