<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;

class UserPolicy
{
    /** Everyone can write to everyone, except across two offices: offices do not know about each other. */
    public function message(User $user, User $other): Response
    {
        return User::whereKey($other->id)->reachableBy($user)->exists() ? Response::allow() : Response::denyAsNotFound();
    }
}
