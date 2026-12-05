<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\StatsController;
use App\Http\Controllers\Admin\ToolController as AdminToolController;
use App\Http\Controllers\Admin\ToolReviewController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CurrentUserController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\TagController;
use App\Http\Controllers\ToolController;
use App\Http\Controllers\UserController;
use App\Models\Tool;
use App\Models\User;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('/user', CurrentUserController::class);

    // Authorization is `ToolPolicy`, applied with `can` so it runs before validation.
    Route::get('/tools', [ToolController::class, 'index'])->can('viewAny', Tool::class);
    Route::post('/tools', [ToolController::class, 'store'])->can('create', Tool::class);
    Route::get('/tools/{tool}', [ToolController::class, 'show'])->can('view', 'tool');
    // Clients send `POST` with `_method=PUT` (PHP does not parse multipart bodies on a real PUT).
    Route::put('/tools/{tool}', [ToolController::class, 'update'])->can('update', 'tool');
    Route::delete('/tools/{tool}', [ToolController::class, 'destroy'])->can('delete', 'tool');

    // Owner only (`UserPolicy`): a non-owner gets 403 before the controller runs.
    Route::get('/users', [UserController::class, 'index'])->can('viewAny', User::class);

    Route::get('/categories', [CategoryController::class, 'index']);
    Route::post('/categories', [CategoryController::class, 'store']);
    Route::get('/tags', TagController::class);
    Route::get('/roles', RoleController::class);

    // Owner only. `role:owner` is the coarse gate and runs before `{tool}` is bound (priority set in
    // bootstrap/app.php), so a non-owner gets 403 for every id. The policy is the per-object rule.
    // Stage 3a adds `two-factor.required` to this group. It must ALSO be added to the middleware
    // priority list before `SubstituteBindings` (bootstrap/app.php), like `role`: otherwise `{tool}` is
    // bound (a database lookup, a 404 for a missing id) before the 2FA gate, on every admin route.
    Route::middleware('role:owner')->prefix('admin')->group(function (): void {
        Route::get('/tools', [AdminToolController::class, 'index']);
        Route::post('/tools/{tool}/approve', [ToolReviewController::class, 'approve'])->can('review', 'tool');
        Route::post('/tools/{tool}/reject', [ToolReviewController::class, 'reject'])->can('review', 'tool');
        Route::get('/stats', StatsController::class);
        Route::get('/audit-logs', AuditLogController::class);
    });
});
