<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

class EmployeeAccountController extends Controller
{
    /**
     * Create a new login account and link it to the employee.
     */
    public function store(Request $request, Employee $employee): RedirectResponse
    {
        $this->authorize('manageAccount', $employee);

        if ($employee->user_id) {
            return back()->with('error', 'This employee already has an associated user account.');
        }

        $allowedRoles = $request->user()->isSuperAdmin()
            ? [...User::STAFF_ROLES, 'Administrator']
            : User::STAFF_ROLES;

        $validated = $request->validate([
            'username' => ['required', 'string', 'alpha_num', 'min:3', 'max:50', 'unique:users,username'],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role' => ['required', 'string', 'in:' . implode(',', $allowedRoles)],
            'is_active' => ['boolean'],
        ]);

        DB::transaction(function () use ($validated, $employee, $request) {
            $lockedEmployee = Employee::whereKey($employee->id)->lockForUpdate()->firstOrFail();
            if ($lockedEmployee->user_id !== null) {
                throw ValidationException::withMessages([
                    'username' => 'This employee already has an associated user account.',
                ]);
            }

            $user = User::create([
                'name' => $employee->full_name,
                'username' => $validated['username'],
                'email' => $validated['email'] ?? null,
                'password' => $validated['password'],
                'is_active' => $request->boolean('is_active', true),
            ]);

            $user->assignRole($validated['role']);

            $lockedEmployee->user_id = $user->id;
            $lockedEmployee->save();
        });

        return back()->with('success', "Login account for {$employee->full_name} created successfully (@{$validated['username']}).");
    }

    /**
     * Link an existing user account to this employee.
     */
    public function link(Request $request, Employee $employee): RedirectResponse
    {
        $this->authorize('manageAccount', $employee);

        if ($employee->user_id) {
            return back()->with('error', 'This employee already has a linked account. Unlink the current account first.');
        }

        $validated = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
        ]);

        $userId = $validated['user_id'];
        $linkedUser = User::findOrFail($userId);
        DB::transaction(function () use ($employee, $userId) {
            $lockedEmployee = Employee::whereKey($employee->id)->lockForUpdate()->firstOrFail();
            $linkedUser = User::whereKey($userId)->lockForUpdate()->firstOrFail();

            if ($lockedEmployee->user_id !== null) {
                throw ValidationException::withMessages([
                    'user_id' => 'This employee already has a linked account.',
                ]);
            }

            $hasRoles = $linkedUser->roles()->exists();
            $hasStaffRole = $linkedUser->hasAnyRole(User::STAFF_ROLES);
            $hasIndependentRole = $linkedUser->hasAnyRole([
                'Super Administrator',
                'Administrator',
                'Student',
                'Applicant',
            ]);

            if (($hasRoles && ! $hasStaffRole) || $hasIndependentRole) {
                throw ValidationException::withMessages([
                    'user_id' => 'Administrator, student and applicant accounts cannot be linked to employee records.',
                ]);
            }

            if (Employee::where('user_id', $userId)->exists()) {
                throw ValidationException::withMessages([
                    'user_id' => 'The selected user account is already linked to another employee.',
                ]);
            }

            $lockedEmployee->user_id = $linkedUser->id;
            $lockedEmployee->save();
        });

        return back()->with('success', "Linked account @{$linkedUser->username} to employee {$employee->full_name}.");
    }

    /**
     * Unlink the user account from this employee without deleting the user.
     */
    public function unlink(Employee $employee): RedirectResponse
    {
        $this->authorize('manageAccount', $employee);

        if (! $employee->user_id) {
            return back()->with('error', 'This employee has no linked account to unlink.');
        }

        DB::transaction(function () use ($employee) {
            $user = User::whereKey($employee->user_id)->lockForUpdate()->first();
            if ($user) {
                // An unlinked staff account must never remain usable for login.
                $user->is_active = false;
                $user->save();
            }

            $employee->user_id = null;
            $employee->save();
        });

        return back()->with('success', "Account unlinked from {$employee->full_name}. The preserved user account has been deactivated.");
    }

    /**
     * Toggle login account active/inactive status.
     */
    public function toggleActive(Employee $employee): RedirectResponse
    {
        if (! $employee->user) {
            return back()->with('error', 'This employee has no user account.');
        }

        $user = $employee->user;
        $this->authorize('toggleStatus', $user);

        if (! $user->employee()->exists() || ! $user->isStaffAccount()) {
            abort(403, 'Only a linked staff account can be activated from an employee profile.');
        }

        $user->is_active = ! $user->is_active;
        $user->save();

        $statusText = $user->is_active ? 'activated' : 'deactivated';

        return back()->with('success', "Account @{$user->username} has been {$statusText}.");
    }

    /**
     * Reset the linked employee's account password.
     */
    public function resetPassword(Request $request, Employee $employee): RedirectResponse
    {
        if (! $employee->user) {
            return back()->with('error', 'This employee has no user account.');
        }

        $user = $employee->user;
        $this->authorize('resetPassword', $user);
        if (! $user->employee()->exists() || ! $user->isStaffAccount()) {
            return back()->with('error', 'Only a linked staff account can have its password reset from an employee profile.');
        }

        $validated = $request->validate([
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user->password = $validated['password'];
        $user->must_change_password = true;
        $user->password_changed_at = null;
        $user->save();

        return back()->with('success', "Password for @{$user->username} has been reset successfully.");
    }
}
