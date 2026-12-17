<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeCategory;
use App\Models\User;
use Database\Seeders\EmployeeCategoriesSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffAccountAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(EmployeeCategoriesSeeder::class);
    }


    public function test_user_administration_cannot_create_a_standalone_staff_account(): void
    {
        $admin = User::factory()->create(['username' => 'staff_admin']);
        $admin->assignRole('Administrator');

        $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'Unattached Teacher',
            'username' => 'unattachedteacher',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'role' => 'Teacher',
            'is_active' => true,
        ])->assertSessionHasErrors('role');

        $this->assertDatabaseMissing('users', ['username' => 'unattachedteacher']);
    }

    public function test_unlinked_staff_account_cannot_log_in_even_with_correct_password(): void
    {
        $user = User::factory()->create([
            'username' => 'unlinked_teacher',
            'password' => 'Password123!',
            'is_active' => true,
        ]);
        $user->assignRole('Teacher');

        $this->post(route('login.attempt'), [
            'username' => 'unlinked_teacher',
            'password' => 'Password123!',
        ])->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_linked_staff_account_can_log_in(): void
    {
        $user = User::factory()->create([
            'username' => 'linked_teacher',
            'password' => 'Password123!',
            'is_active' => true,
        ]);
        $user->assignRole('Teacher');

        Employee::create([
            'employee_number' => 'STAFF/'.date('Y').'/9001',
            'user_id' => $user->id,
            'first_name' => 'Linked',
            'last_name' => 'Teacher',
            'phone_number' => '08012345678',
            'residential_address' => 'School Address',
            'employee_category_id' => EmployeeCategory::first()->id,
            'job_title' => 'Teacher',
            'employment_type' => 'Full-time',
            'date_employed' => now()->toDateString(),
            'employment_status' => 'Active',
        ]);

        $this->post(route('login.attempt'), [
            'username' => 'linked_teacher',
            'password' => 'Password123!',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_temporary_password_requires_first_login_change(): void
    {
        $user = User::factory()->create([
            'username' => 'temporary_staff',
            'password' => 'Password123!',
            'is_active' => true,
            'must_change_password' => true,
        ]);
        $user->assignRole('Teacher');

        Employee::create([
            'employee_number' => 'STAFF/' . date('Y') . '/9101',
            'user_id' => $user->id,
            'first_name' => 'Temporary',
            'last_name' => 'Staff',
            'phone_number' => '08012345678',
            'residential_address' => 'School Address',
            'employee_category_id' => EmployeeCategory::first()->id,
            'job_title' => 'Teacher',
            'employment_type' => 'Full-time',
            'date_employed' => now()->toDateString(),
            'employment_status' => 'Active',
        ]);

        $this->post(route('login.attempt'), [
            'username' => 'temporary_staff',
            'password' => 'Password123!',
        ])->assertRedirect(route('password.change'));

        $this->put(route('password.update'), [
            'password' => 'NewSecurePassword123!',
            'password_confirmation' => 'NewSecurePassword123!',
        ])->assertRedirect(route('dashboard'));

        $user->refresh();
        $this->assertFalse($user->must_change_password);
        $this->assertNotNull($user->password_changed_at);
    }

    public function test_student_and_roleless_admission_applicant_accounts_remain_eligible_to_log_in(): void
    {
        $student = User::factory()->create([
            'username' => 'student_login',
            'password' => 'Password123!',
            'is_active' => true,
        ]);
        $student->assignRole('Student');

        $this->post(route('login.attempt'), [
            'username' => 'student_login',
            'password' => 'Password123!',
        ])->assertRedirect(route('dashboard'));

        auth()->logout();

        $applicant = User::factory()->create([
            'username' => 'applicant_login',
            'password' => 'Password123!',
            'is_active' => true,
        ]);
        $applicant->assignRole('Applicant');

        $this->post(route('login.attempt'), [
            'username' => 'applicant_login',
            'password' => 'Password123!',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($applicant);
    }
}
