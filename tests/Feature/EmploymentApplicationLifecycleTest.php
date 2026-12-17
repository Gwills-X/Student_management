<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeCategory;
use App\Models\EmploymentApplication;
use App\Models\User;
use Database\Seeders\EmployeeCategoriesSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmploymentApplicationLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(EmployeeCategoriesSeeder::class);
    }

    private function admin(): User
    {
        $user = User::factory()->create([
            'username' => 'employment_admin_' . uniqid(),
            'is_active' => true,
        ]);
        $user->assignRole('Administrator');
        return $user;
    }

    public function test_admin_can_create_application_and_convert_existing_person(): void
    {
        $admin = $this->admin();
        $person = User::factory()->create([
            'username' => 'applicant_person_' . uniqid(),
            'is_active' => false,
            'has_login_credentials' => false,
        ]);
        $category = EmployeeCategory::first();

        $this->actingAs($admin)->post(route('employment-applications.store'), [
            'applicant_user_id' => $person->id,
            'position_applied_for' => 'Mathematics Teacher',
            'department' => 'Sciences',
            'application_date' => now()->toDateString(),
            'status' => 'Approved',
        ])->assertSessionHas('success');

        $application = EmploymentApplication::firstOrFail();

        $this->actingAs($admin)->post(route('employment-applications.convert', $application), [
            'first_name' => 'Ada',
            'last_name' => 'Okafor',
            'phone_number' => '08012345678',
            'email' => null,
            'residential_address' => '12 School Road',
            'employee_category_id' => $category->id,
            'job_title' => 'Mathematics Teacher',
            'department' => 'Sciences',
            'employment_type' => 'Full-time',
            'date_employed' => now()->toDateString(),
            'employment_status' => 'Active',
            'system_role' => 'Teacher',
            'generate_login' => true,
        ])->assertSessionHas('success');

        $application->refresh();
        $person->refresh();

        $this->assertNotNull($application->converted_employee_id);
        $this->assertDatabaseHas('employees', [
            'employment_application_id' => $application->id,
            'user_id' => $person->id,
            'job_title' => 'Mathematics Teacher',
        ]);
        $this->assertTrue($person->has_login_credentials);
        $this->assertTrue($person->must_change_password);
        $this->assertTrue($person->hasRole('Teacher'));
    }

    public function test_duplicate_employee_conversion_is_rejected(): void
    {
        $admin = $this->admin();
        $person = User::factory()->create(['username' => 'existing_employee_' . uniqid()]);
        $category = EmployeeCategory::first();

        $employee = Employee::create([
            'employee_number' => 'STAFF/' . date('Y') . '/9999',
            'user_id' => $person->id,
            'first_name' => 'Existing',
            'last_name' => 'Employee',
            'phone_number' => '08000000000',
            'residential_address' => 'School',
            'employee_category_id' => $category->id,
            'job_title' => 'Registrar',
            'employment_type' => 'Full-time',
            'date_employed' => now()->toDateString(),
            'employment_status' => 'Active',
        ]);

        $application = EmploymentApplication::create([
            'applicant_user_id' => $person->id,
            'application_number' => 'EMP/' . date('Y') . '/9999',
            'position_applied_for' => 'Registrar',
            'department' => 'Administration',
            'application_date' => now()->toDateString(),
            'status' => 'Approved',
            'created_by' => $admin->id,
        ]);

        $this->actingAs($admin)->post(route('employment-applications.convert', $application), [
            'first_name' => 'Existing',
            'last_name' => 'Employee',
            'phone_number' => '08000000000',
            'residential_address' => 'School',
            'employee_category_id' => $category->id,
            'job_title' => 'Registrar',
            'department' => 'Administration',
            'employment_type' => 'Full-time',
            'date_employed' => now()->toDateString(),
            'employment_status' => 'Active',
            'system_role' => 'Registrar',
            'generate_login' => false,
        ])->assertSessionHasErrors('conversion');

        $this->assertDatabaseCount('employees', 1);
    }
}
