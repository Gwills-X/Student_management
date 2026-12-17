<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use App\Models\Employee;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    /**
     * Display a listing of user accounts.
     */
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', User::class);

        $filters = $request->only(['search', 'role', 'is_active', 'linked_status', 'tab']);

        $manageableUsers = User::query()
            ->when(
                ! $request->user()->isSuperAdmin(),
                fn ($query) => $query->whereDoesntHave('roles', fn ($roleQuery) => $roleQuery->whereIn('name', User::ADMINISTRATOR_ROLES))
            );

        $users = $manageableUsers
            ->clone()
            ->with([
                'roles:id,name',
                'employee:id,user_id,employee_number,first_name,middle_name,last_name,job_title,department,employment_status',
                'employmentApplications:id,applicant_user_id,application_number,status,position_applied_for,converted_employee_id',
                'admissionApplications:id,applicant_user_id,application_number,status,converted_student_id',
                'student:id,user_id,admission_number,status,academic_session_id,class_level_id',
            ])
            ->when($filters['search'] ?? null, function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('username', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->when($filters['role'] ?? null, function ($query, $role) {
                $query->role($role);
            })
            ->when(isset($filters['is_active']) && $filters['is_active'] !== '', function ($query) use ($filters) {
                $query->where('is_active', $filters['is_active'] === 'active' || $filters['is_active'] === '1' || $filters['is_active'] === true);
            })
            ->when($filters['linked_status'] ?? null, function ($query, $status) {
                if ($status === 'linked') {
                    $query->has('employee');
                } elseif ($status === 'standalone') {
                    $query->doesntHave('employee');
                }
            })
            ->when(($filters['tab'] ?? 'all') === 'employment_applicants', fn ($query) => $query->has('employmentApplications'))
            ->when(($filters['tab'] ?? 'all') === 'employees', fn ($query) => $query->has('employee'))
            ->when(($filters['tab'] ?? 'all') === 'admission_applicants', fn ($query) => $query->has('admissionApplications'))
            ->when(($filters['tab'] ?? 'all') === 'students', fn ($query) => $query->has('student'))
            ->when(($filters['tab'] ?? 'all') === 'no_login', fn ($query) => $query->where(function ($query) {
                $query->where('has_login_credentials', false)
                    ->orWhere('is_active', false);
            }))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $currentUser = auth()->user();
        $availableRoleNames = $currentUser->isSuperAdmin()
            ? Role::pluck('name')
            : User::MANAGEABLE_BY_ADMINISTRATOR_ROLES;
        $creatableRoleNames = $currentUser->isSuperAdmin()
            ? User::INDEPENDENT_ACCOUNT_ROLES
            : ['Student', 'Applicant'];

        $eligibleUnlinkedEmployees = Employee::query()
            ->whereNull('user_id')
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get(['id', 'employee_number', 'first_name', 'middle_name', 'last_name', 'job_title']);

        $stats = [
            'total' => $manageableUsers->clone()->count(),
            'active' => $manageableUsers->clone()->where('is_active', true)->count(),
            'inactive' => $manageableUsers->clone()->where('is_active', false)->count(),
            'linked' => $manageableUsers->clone()->has('employee')->count(),
            'standalone' => $manageableUsers->clone()->doesntHave('employee')->count(),
        ];

        return Inertia::render('Users/Index', [
            'users' => $users,
            'filters' => $filters,
            'availableRoles' => $availableRoleNames,
            'creatableRoles' => $creatableRoleNames,
            'canDeleteUsers' => $request->user()->can('deleteAny', User::class),
            'stats' => $stats,
            'eligibleUnlinkedEmployees' => $eligibleUnlinkedEmployees,
            'application_admin' => $request->routeIs('admin.users.index'),
        ]);
    }

    /**
     * Store a newly created standalone user account.
     */
    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', User::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'alpha_num', 'min:3', 'max:50', 'unique:users,username'],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role' => ['required', 'string', 'exists:roles,name'],
            'is_active' => ['boolean'],
        ]);

        $this->authorize('assignRoles', [new User(), $validated['role']]);

        // Lower-level staff accounts must be created from an existing employee profile.
        if (! in_array($validated['role'], User::INDEPENDENT_ACCOUNT_ROLES, true)) {
            return back()->withErrors([
                'role' => 'Staff login accounts must be created from the employee profile after the employee has been registered.',
            ])->withInput();
        }

        $user = User::create([
            'name' => $validated['name'],
            'username' => $validated['username'],
            'email' => $validated['email'] ?? null,
            'password' => $validated['password'],
            'is_active' => $request->boolean('is_active', true),
        ]);

        $user->assignRole($validated['role']);

        return back()->with('success', "User account @{$user->username} was created successfully.");
    }

    /**
     * Update user details and role.
     */
    public function update(Request $request, User $user): RedirectResponse
    {
        $this->authorize('update', $user);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email,' . $user->id],
            'role' => ['required', 'string', 'exists:roles,name'],
            'is_active' => ['boolean'],
        ]);

        $this->authorize('assignRoles', [$user, $validated['role']]);

        // A legacy unlinked staff account must be relinked from an employee
        // profile before it can be edited into another staff identity.
        if ($user->isStaffAccount() && ! $user->employee()->exists()) {
            return back()->withErrors([
                'role' => 'This legacy staff account is not linked to an employee. Link it from an employee profile before changing its role.',
            ])->withInput();
        }

        // Keep account identity aligned with its relationship: employee-linked
        // accounts use staff roles; student/applicant accounts remain independent.
        $isEmployeeLinked = $user->employee()->exists();
        $targetRequiresEmployee = ! in_array($validated['role'], User::INDEPENDENT_ACCOUNT_ROLES, true);
        if ($isEmployeeLinked !== $targetRequiresEmployee) {
            return back()->withErrors([
                'role' => $isEmployeeLinked
                    ? 'An employee-linked account must keep a staff role.'
                    : 'This account must be linked to an employee before it can receive this role.',
            ])->withInput();
        }

        // Prevent self-deactivation
        if (auth()->id() === $user->id && ! $request->boolean('is_active', true)) {
            return back()->with('error', 'You cannot deactivate your own user account.');
        }

        $user->name = $validated['name'];
        $user->email = $validated['email'] ?? null;

        // Only update is_active if not a Super Administrator (Super Admins are always active)
        if (! $user->hasRole('Super Administrator')) {
            $user->is_active = $request->boolean('is_active', true);
        }

        $user->save();

        // Update role
        $user->syncRoles([$validated['role']]);

        return back()->with('success', "User @{$user->username} updated successfully.");
    }

    public function show(User $user): Response
    {
        $this->authorize('view', $user);

        $user->load([
            'roles:id,name',
            'employee.category:id,name',
            'employmentApplications.employee:id,employee_number,job_title,employment_status',
            'admissionApplications.academicSession:id,name',
            'admissionApplications.classLevel:id,name',
            'admissionApplications.assessments',
            'admissionApplications.student:id,admission_number,status',
            'student.application:id,application_number',
            'student.academicSession:id,name',
            'student.classLevel:id,name',
            'student.enrolments.schoolClass:id,name,arm',
            'student.enrolments.session:id,name',
        ]);

        return Inertia::render('Users/Show', [
            'person' => $user,
        ]);
    }

    public function destroy(User $user): RedirectResponse
    {
        $this->authorize('delete', $user);

        $user->delete();

        return back()->with('success', "User account @{$user->username} was deleted successfully.");
    }

    /**
     * Toggle active/inactive status for a user account.
     */
    public function toggleStatus(User $user): RedirectResponse
    {
        $this->authorize('toggleStatus', $user);

        if (! $user->is_active && $user->isStaffAccount() && ! $user->employee()->exists()) {
            return back()->with('error', 'This staff account cannot be activated until it is linked to an employee.');
        }

        $user->is_active = ! $user->is_active;
        $user->save();

        $status = $user->is_active ? 'activated' : 'deactivated';

        return back()->with('success', "User @{$user->username} has been {$status}.");
    }

    /**
     * Reset password for a user account.
     */
    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        $this->authorize('resetPassword', $user);

        if ($user->isStaffAccount() && ! $user->employee()->exists()) {
            return back()->with('error', 'This staff account cannot have a password reset until it is linked to an employee.');
        }

        $validated = $request->validate([
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user->password = $validated['password'];
        $user->must_change_password = true;
        $user->password_changed_at = null;
        $user->save();

        return back()->with('success', "Password for @{$user->username} was reset successfully.");
    }

    /**
     * Link an existing staff account to an employee record.
     */
    public function linkEmployee(Request $request, User $user): RedirectResponse
    {
        $this->authorize('update', $user);

        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
        ]);

        $hasRoles = $user->roles()->exists();
        $hasStaffRole = $user->hasAnyRole(User::STAFF_ROLES);
        $hasIndependentRole = $user->hasAnyRole([
            'Super Administrator',
            'Administrator',
            'Student',
            'Applicant',
        ]);

        if (($hasRoles && ! $hasStaffRole) || $hasIndependentRole) {
            return back()->withErrors([
                'employee_id' => 'Administrator, student and applicant accounts cannot be linked to employee records.',
            ]);
        }

        if ($user->employee()->exists()) {
            return back()->withErrors([
                'employee_id' => 'This user account is already linked to an employee.',
            ]);
        }

        DB::transaction(function () use ($validated, $user) {
            $employee = Employee::whereKey($validated['employee_id'])->lockForUpdate()->firstOrFail();
            $lockedUser = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            $this->authorize('manageAccount', $employee);

            if ($employee->user_id !== null) {
                throw ValidationException::withMessages([
                    'employee_id' => 'The selected employee already has a linked account.',
                ]);
            }

            if ($lockedUser->employee()->exists()) {
                throw ValidationException::withMessages([
                    'employee_id' => 'The selected user account is already linked to another employee.',
                ]);
            }

            $employee->user_id = $lockedUser->id;
            $employee->save();
        });

        return back()->with('success', "Linked account @{$user->username} to the selected employee.");
    }
}
