<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ApplicationAdminPanelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_super_admin_can_open_the_admin_dashboard_when_maintenance_is_disabled(): void
    {
        config([
            'maintenance.enabled' => false,
            'maintenance.password_hash' => null,
        ]);

        $this->actingAs($this->userWithRole('Super Administrator'))
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Maintenance/Index')
                ->where('application_admin', true)
            );
    }

    public function test_admin_user_management_uses_the_admin_panel_route_and_layout_flag(): void
    {
        config([
            'maintenance.enabled' => false,
            'maintenance.password_hash' => null,
        ]);

        $this->actingAs($this->userWithRole('Super Administrator'))
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Users/Index')
                ->where('application_admin', true)
            );
    }

    public function test_school_administrator_keeps_school_user_management_access(): void
    {
        $this->actingAs($this->userWithRole('Administrator'))
            ->get(route('users.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Users/Index')
                ->where('application_admin', false)
            );
    }

    public function test_non_super_admin_cannot_access_admin_panel_or_admin_user_mutations(): void
    {
        $teacher = $this->userWithRole('Teacher');

        $this->actingAs($teacher)
            ->get(route('admin.dashboard'))
            ->assertForbidden();

        $this->actingAs($teacher)
            ->get(route('admin.users.index'))
            ->assertForbidden();

        $this->actingAs($teacher)
            ->post(route('admin.users.store'), [])
            ->assertForbidden();
    }

    public function test_super_admin_login_still_lands_on_the_school_dashboard(): void
    {
        $admin = $this->userWithRole('Super Administrator');

        $this->post(route('login.attempt'), [
            'username' => $admin->username,
            'password' => 'password',
        ])->assertRedirect(route('dashboard'));
    }

    private function userWithRole(string $roleName): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findByName($roleName));

        return $user;
    }
}
