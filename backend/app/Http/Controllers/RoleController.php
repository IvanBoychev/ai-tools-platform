<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Http\Resources\RoleResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class RoleController extends Controller
{
    /**
     * Every role as `{ value, label }`, in enum order. The enum is the only source of roles.
     */
    public function __invoke(): AnonymousResourceCollection
    {
        return RoleResource::collection(Role::cases());
    }
}
