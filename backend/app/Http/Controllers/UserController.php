<?php

namespace App\Http\Controllers;

use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Authorization lives in `UserPolicy` and is applied by the `can` middleware in routes/api.php.
 */
class UserController extends Controller
{
    /**
     * Every user, ordered by name. Not paginated: this is an internal team list
     * (backlog: paginate if it grows beyond ~100 users).
     */
    public function index(): AnonymousResourceCollection
    {
        return UserResource::collection(
            User::query()->orderBy('name')->orderBy('id')->get(),
        );
    }
}
