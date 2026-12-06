<?php

namespace App\Enums;

/**
 * What an audit log row records (`docs/specs/day-4-security.md`, D7). Cases are added
 * together with the code that logs them.
 */
enum AuditAction: string
{
    case ToolCreated = 'tool.created';
    case ToolUpdated = 'tool.updated';
    case ToolDeleted = 'tool.deleted';
    case ToolApproved = 'tool.approved';
    case ToolRejected = 'tool.rejected';

    /** The owner removed someone else's comment (metadata: ids only, never the text). */
    case CommentDeletedByOwner = 'comment.deleted_by_owner';

    case AuthLogin = 'auth.login';
    case AuthLoginFailed = 'auth.login_failed';
    case AuthLogout = 'auth.logout';
    case AuthTwoFactorChallengeFailed = 'auth.two_factor_challenge_failed';
    case AuthRecoveryCodeUsed = 'auth.recovery_code_used';
    case AuthTwoFactorEnabled = 'auth.two_factor_enabled';
    case AuthTwoFactorDisabled = 'auth.two_factor_disabled';
    case AuthRecoveryCodesRegenerated = 'auth.recovery_codes_regenerated';

    case AdminTwoFactorReset = 'admin.two_factor_reset';
    case SettingsUpdated = 'settings.updated';
}
