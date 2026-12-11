<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    /**
     * Intercept all checks: Super Administrator has all permissions.
     */
    public function before(User $user, string $ability, mixed ...$arguments): ?bool
    {
        if ($user->hasRole('Super Administrator')) {
            if (
                $ability === 'delete'
                && isset($arguments[0])
                && $arguments[0] instanceof User
                && $arguments[0]->hasRole('Super Administrator')
            ) {
                return false;
            }

            return true;
        }

        return null;
    }

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('users.view');
    }

    public function view(User $user, User $model): bool
    {
        return $user->hasPermissionTo('users.view') && $model->canBeManagedBy($user);
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('users.create');
    }

    public function update(User $user, User $model): bool
    {
        if (! $model->canBeManagedBy($user)) {
            return false;
        }

        return $user->hasPermissionTo('users.edit');
    }

    public function delete(User $user, User $model): bool
    {
        if ($model->hasRole('Super Administrator')) {
            return false;
        }

        if (! $model->canBeManagedBy($user)) {
            return false;
        }

        // Users cannot delete their own account
        if ($user->id === $model->id) {
            return false;
        }

        return $user->hasPermissionTo('users.delete');
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasPermissionTo('users.delete');
    }

    public function toggleStatus(User $user, User $model): bool
    {
        if (! $model->canBeManagedBy($user)) {
            return false;
        }

        // Users cannot deactivate their own account
        if ($user->id === $model->id) {
            return false;
        }

        return $user->hasPermissionTo('users.activate');
    }

    public function resetPassword(User $user, User $model): bool
    {
        if (! $model->canBeManagedBy($user)) {
            return false;
        }

        return $user->hasPermissionTo('users.reset_password');
    }

    public function assignRoles(User $user, User $model, ?string $targetRole = null): bool
    {
        if (! $user->hasPermissionTo('roles.assign')) {
            return false;
        }

        if (! $model->canBeManagedBy($user)) {
            return false;
        }

        if ($targetRole !== null && ! $model->canAssignRole($user, $targetRole)) {
            return false;
        }

        return true;
    }
}
