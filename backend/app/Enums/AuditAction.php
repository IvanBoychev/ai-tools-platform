<?php

namespace App\Enums;

/**
 * What an audit log row records (`docs/specs/day-4-security.md`, D7). Cases are added
 * together with the code that logs them: later stages add the auth, 2FA, admin and settings actions.
 */
enum AuditAction: string
{
    case ToolCreated = 'tool.created';
    case ToolUpdated = 'tool.updated';
    case ToolDeleted = 'tool.deleted';
    case ToolApproved = 'tool.approved';
    case ToolRejected = 'tool.rejected';
}
