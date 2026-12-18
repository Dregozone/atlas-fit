<?php

namespace App\Policies;

use App\Models\MealItem;
use App\Models\User;

/**
 * Shared foods (no owner) are visible to everyone and edited by no one here. A user's own foods
 * are visible to, and editable by, only them. Admins can make a personal food shared.
 */
class MealItemPolicy
{
    /**
     * Whether the user can see the food and log it.
     */
    public function view(User $user, MealItem $mealItem): bool
    {
        return $mealItem->isShared() || $mealItem->isOwnedBy($user);
    }

    public function update(User $user, MealItem $mealItem): bool
    {
        return $mealItem->isOwnedBy($user);
    }

    public function delete(User $user, MealItem $mealItem): bool
    {
        return $mealItem->isOwnedBy($user);
    }

    /**
     * Whether the user can make a personal food shared with everyone.
     */
    public function promote(User $user, MealItem $mealItem): bool
    {
        return (bool) $user->is_admin && ! $mealItem->isShared();
    }
}
