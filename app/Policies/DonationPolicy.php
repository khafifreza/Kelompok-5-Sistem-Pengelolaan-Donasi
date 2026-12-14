<?php

namespace App\Policies;

use App\Models\Donation;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class DonationPolicy
{
    public function view(User $user, Donation $donation): bool
    {
        return $user->role === User::ROLE_ADMIN || $user->id === $donation->user_id;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Donation $donation): bool
    {
        return $user->role === User::ROLE_ADMIN || $user->id === $donation->user_id;
    }

    public function delete(User $user, Donation $donation): bool
    {
        return $user->role === User::ROLE_ADMIN;
    }

    public function restore(User $user, Donation $donation): bool
    {
        return $user->role === User::ROLE_ADMIN;
    }
}