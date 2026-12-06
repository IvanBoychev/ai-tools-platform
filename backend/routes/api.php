<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\StatsController;
use App\Http\Controllers\Admin\ToolController as AdminToolController;
use App\Http\Controllers\Admin\ToolReviewController;
use App\Http\Controllers\Admin\UserTwoFactorResetController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CurrentUserController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\TagController;
use App\Http\Controllers\ToolCommentController;
use App\Http\Controllers\ToolController;
use App\Http\Controllers\ToolRatingController;
use App\Http\Controllers\UserController;
use App\Models\Tool;
use App\Models\User;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function (): void {
    // The ONLY authenticated API route without `two-factor.required`: the frontend must be able to ask
    // "who am I and is my 2FA set up" to know where to send a locked-out user. It returns no
    // secrets (`UserResource` is a whitelist). Fortify's own routes (logout, password confirmation,
    // the 2FA setup) are not API routes and have no such middleware either. A test walks the route
    // table and fails when a route is not classified (Day 4, D3).
    Route::get('/user', CurrentUserController::class);

    // A user who must have 2FA (the owner always, everyone under the `all` policy) and has no
    // confirmed one gets 403 `two_factor_required` on everything below.
    Route::middleware('two-factor.required')->group(function (): void {
        // Authorization is `ToolPolicy`, applied with `can` so it runs before validation.
        Route::get('/tools', [ToolController::class, 'index'])->can('viewAny', Tool::class);
        Route::post('/tools', [ToolController::class, 'store'])->can('create', Tool::class);
        Route::get('/tools/{tool}', [ToolController::class, 'show'])->can('view', 'tool');
        // Clients send `POST` with `_method=PUT` (PHP does not parse multipart bodies on a real PUT).
        Route::put('/tools/{tool}', [ToolController::class, 'update'])->can('update', 'tool');
        Route::delete('/tools/{tool}', [ToolController::class, 'destroy'])->can('delete', 'tool');

        // Ratings and comments (Day 5, D3/D4). NOT under `role:owner`: moderation is per object, in the policies.
        // `{tool}` only resolves to a tool the caller can see and `{comment}` only through such a tool
        // (AppServiceProvider), so a hidden one is the same 404 as a missing id. Approved-only is a 422 from the
        // form requests. The throttles run before the bindings, so every attempt counts.
        Route::put('/tools/{tool}/rating', [ToolRatingController::class, 'update'])
            ->can('rate', 'tool')
            ->middleware('throttle:ratings');
        Route::delete('/tools/{tool}/rating', [ToolRatingController::class, 'destroy'])
            ->can('rate', 'tool')
            ->middleware('throttle:ratings');
        Route::get('/tools/{tool}/comments', [ToolCommentController::class, 'index'])->can('view', 'tool');
        Route::post('/tools/{tool}/comments', [ToolCommentController::class, 'store'])
            ->can('comment', 'tool')
            ->middleware('throttle:comments');
        Route::patch('/comments/{comment}', [ToolCommentController::class, 'update'])
            ->can('update', 'comment')
            ->middleware('throttle:comment-edits');
        Route::delete('/comments/{comment}', [ToolCommentController::class, 'destroy'])->can('delete', 'comment');

        // Owner only (`UserPolicy`): a non-owner gets 403 before the controller runs.
        Route::get('/users', [UserController::class, 'index'])->can('viewAny', User::class);

        Route::get('/categories', [CategoryController::class, 'index']);
        Route::post('/categories', [CategoryController::class, 'store']);
        Route::get('/tags', TagController::class);
        Route::get('/roles', RoleController::class);

        // Owner only. `role:owner` is the coarse gate; `role` and `two-factor.required` both run before
        // `{tool}`/`{user}` are bound (priority list in bootstrap/app.php), so a non-owner, or an owner
        // without 2FA, gets the same 403 for every id. The policy is the per-object rule.
        Route::middleware(['role:owner', 'throttle:admin'])->prefix('admin')->group(function (): void {
            Route::get('/tools', [AdminToolController::class, 'index']);
            Route::post('/tools/{tool}/approve', [ToolReviewController::class, 'approve'])->can('review', 'tool');
            Route::post('/tools/{tool}/reject', [ToolReviewController::class, 'reject'])->can('review', 'tool');
            Route::get('/stats', StatsController::class);
            Route::get('/audit-logs', AuditLogController::class);

            // Sensitive: the owner confirmed their password in the last 15 minutes (`password.confirm`,
            // JSON answer 423). The policy runs first, so resetting oneself is 403, not 423.
            Route::get('/settings', [SettingsController::class, 'show']);
            Route::put('/settings', [SettingsController::class, 'update'])->middleware('password.confirm');
            Route::post('/users/{user}/two-factor/reset', UserTwoFactorResetController::class)
                ->can('resetTwoFactor', 'user')
                ->middleware('password.confirm');
        });
    });
});
