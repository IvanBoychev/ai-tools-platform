<?php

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
});
