<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\EmployeeCategory;
use App\Models\EmploymentApplication;
use App\Models\User;
use App\Services\EmploymentApplicationNumberGenerator;
use App\Services\EmployeeNumberGenerator;
use App\Services\TemporaryCredentialGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class EmploymentApplicationController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', EmploymentApplication::class);

        $filters = $request->only(['search', 'status', 'department']);
        $applications = EmploymentApplication::query()
            ->with(['applicant:id,name,username,email,is_active', 'employee:id,employee_number,job_title,employment_status', 'decisionBy:id,name'])
            ->when($filters['search'] ?? null, function ($query, $search) {
                $query->where(function ($query) use ($search) {
                    $query->where('application_number', 'like', "%{$search}%")
                        ->orWhere('position_applied_for', 'like', "%{$search}%")
                        ->orWhereHas('applicant', fn ($user) => $user
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('username', 'like', "%{$search}%"));
                });
            })
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['department'] ?? null, fn ($query, $department) => $query->where('department', 'like', "%{$department}%"))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('EmploymentApplications/Index', [
            'applications' => $applications,
            'filters' => $filters,
            'statuses' => EmploymentApplication::STATUSES,
            'people' => User::where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'username', 'email']),
            'categories' => EmployeeCategory::where('is_active', true)->get(['id', 'name']),
            'systemRoles' => \Spatie\Permission\Models\Role::whereIn('name', User::STAFF_ROLES)
                ->pluck('name'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', EmploymentApplication::class);

        $validated = $request->validate([
            'applicant_user_id' => ['required', 'integer', 'exists:users,id'],
            'position_applied_for' => ['required', 'string', 'max:150'],
            'department' => ['nullable', 'string', 'max:150'],
            'application_date' => ['required', 'date'],
            'status' => ['required', Rule::in(EmploymentApplication::STATUSES)],
            'notes' => ['nullable', 'string', 'max:4000'],
        ]);

        $application = DB::transaction(function () use ($validated, $request) {
            return EmploymentApplication::create([
                ...$validated,
                'application_number' => EmploymentApplicationNumberGenerator::generate(),
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);
        });

        return back()->with('success', "Employment application {$application->application_number} created.");
    }

    public function storePerson(Request $request): RedirectResponse
    {
        $this->authorize('create', EmploymentApplication::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
        ]);

        $base = strtolower(preg_replace('/[^a-z0-9]+/i', '', str($validated['name'])->slug('')));
        $base = substr($base ?: 'person', 0, 30);
        $username = $base;
        $suffix = 1;
        while (User::where('username', $username)->exists()) {
            $text = (string) $suffix++;
            $username = substr($base, 0, 50 - strlen($text)) . $text;
        }

        $user = User::create([
            'name' => $validated['name'],
            'username' => $username,
            'email' => $validated['email'] ?? null,
            'password' => Hash::make(TemporaryCredentialGenerator::password()),
            'is_active' => false,
            'has_login_credentials' => false,
            'must_change_password' => false,
        ]);

        return back()->with('success', "Person {$user->name} was registered. They do not have login credentials yet.");
    }

    public function updateStatus(Request $request, EmploymentApplication $application): RedirectResponse
    {
        $this->authorize('updateStatus', $application);

        $validated = $request->validate([
            'status' => ['required', Rule::in(EmploymentApplication::STATUSES)],
            'decision_remarks' => ['nullable', 'string', 'max:4000'],
        ]);

        if ($application->isConverted() && $validated['status'] !== $application->status) {
            throw ValidationException::withMessages([
                'status' => 'Converted applications cannot be changed back to an earlier status.',
            ]);
        }

        $application->update([
            'status' => $validated['status'],
            'decision_remarks' => $validated['decision_remarks'] ?? $application->decision_remarks,
            'decision_by' => in_array($validated['status'], ['Approved', 'Rejected'], true) ? $request->user()->id : $application->decision_by,
            'decision_at' => in_array($validated['status'], ['Approved', 'Rejected'], true) ? now() : $application->decision_at,
            'updated_by' => $request->user()->id,
        ]);

        return back()->with('success', "Employment application status changed to {$validated['status']}.");
    }

    public function convert(Request $request, EmploymentApplication $application): RedirectResponse
    {
        $this->authorize('convert', $application);

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'gender' => ['nullable', 'in:Male,Female,Other'],
            'phone_number' => ['required', 'string', 'max:25'],
            'email' => ['nullable', 'email', 'max:255'],
            'residential_address' => ['required', 'string', 'max:1000'],
            'employee_category_id' => ['required', 'exists:employee_categories,id'],
            'job_title' => ['required', 'string', 'max:150'],
            'department' => ['nullable', 'string', 'max:150'],
            'employment_type' => ['required', 'in:Full-time,Part-time,Contract,Probation,Temporary'],
            'date_employed' => ['required', 'date'],
            'employment_status' => ['required', 'in:Active,On Leave,Suspended,Retired,Resigned,Terminated'],
            'system_role' => ['required', 'string', 'exists:roles,name'],
            'generate_login' => ['boolean'],
        ]);

        if ($application->status !== 'Approved') {
            return back()->withErrors(['conversion' => 'Only approved employment applications can be converted.']);
        }

        if ($application->isConverted()) {
            return back()->withErrors(['conversion' => 'This employment application has already been converted.']);
        }

        if (! $request->user()->canAssignRole($request->user(), $validated['system_role'])) {
            abort(403, 'The system role is outside your authority.');
        }

        $credentials = null;

        DB::transaction(function () use ($application, $validated, $request, &$credentials) {
            $lockedApplication = EmploymentApplication::whereKey($application->id)->lockForUpdate()->firstOrFail();
            $existingEmployee = Employee::where('user_id', $lockedApplication->applicant_user_id)
                ->orWhere('employment_application_id', $lockedApplication->id)
                ->lockForUpdate()
                ->first();

            if ($existingEmployee) {
                throw ValidationException::withMessages([
                    'conversion' => 'This person already has an employee record.',
                ]);
            }

            $person = User::whereKey($lockedApplication->applicant_user_id)->lockForUpdate()->firstOrFail();
            $employeeNumber = EmployeeNumberGenerator::generate();

            $employee = Employee::create([
                'employee_number' => $employeeNumber,
                'user_id' => $person->id,
                'employment_application_id' => $lockedApplication->id,
                'first_name' => $validated['first_name'],
                'middle_name' => $validated['middle_name'] ?? null,
                'last_name' => $validated['last_name'],
                'date_of_birth' => $validated['date_of_birth'] ?? null,
                'gender' => $validated['gender'] ?? null,
                'phone_number' => $validated['phone_number'],
                'email' => $validated['email'] ?? null,
                'residential_address' => $validated['residential_address'],
                'employee_category_id' => $validated['employee_category_id'],
                'job_title' => $validated['job_title'],
                'department' => $validated['department'] ?? null,
                'employment_type' => $validated['employment_type'],
                'date_employed' => $validated['date_employed'],
                'employment_status' => $validated['employment_status'],
            ]);

            if ($request->boolean('generate_login')) {
                if (! $person->has_login_credentials) {
                    $temporaryPassword = TemporaryCredentialGenerator::password();
                    $person->update([
                        'username' => TemporaryCredentialGenerator::staffUsername($person->name, $employeeNumber),
                        'password' => Hash::make($temporaryPassword),
                        'is_active' => true,
                        'has_login_credentials' => true,
                        'must_change_password' => true,
                        'password_changed_at' => null,
                    ]);
                    $credentials = [
                        'username' => $person->username,
                        'temporary_password' => $temporaryPassword,
                    ];
                } else {
                    $person->update(['is_active' => true]);
                }

                $person->syncRoles([$validated['system_role']]);
            }

            $lockedApplication->update([
                'converted_employee_id' => $employee->id,
                'converted_at' => now(),
                'converted_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
                'status' => 'Approved',
            ]);
        });

        $convertedEmployee = $application->fresh()->employee;
        $message = "Employment applicant converted to employee " . ($convertedEmployee?->employee_number ?? 'successfully') . ".";
        if ($credentials) {
            $message .= " Temporary credentials: username {$credentials['username']}, password {$credentials['temporary_password']}";
        }

        return back()->with('success', $message);
    }
}
