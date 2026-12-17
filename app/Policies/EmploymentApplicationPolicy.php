<?php

namespace App\Policies;

use App\Models\EmploymentApplication;
use App\Models\User;

class EmploymentApplicationPolicy
{
    public function before(User $user, string $ability): ?bool
    {
        if ($user->hasRole('Super Administrator')) {
            return true;
        }

        return null;
    }

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('employment_applications.view');
    }

    public function view(User $user, EmploymentApplication $application): bool
    {
        return $user->hasPermissionTo('employment_applications.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('employment_applications.create');
    }

    public function updateStatus(User $user, EmploymentApplication $application): bool
    {
        return $user->hasPermissionTo('employment_applications.edit');
    }

    public function convert(User $user, EmploymentApplication $application): bool
    {
        return $user->hasPermissionTo('employment_applications.convert');
    }
}
