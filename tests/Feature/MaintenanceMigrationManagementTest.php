<?php

namespace Tests\Feature;

use App\Models\MaintenanceLog;
use App\Models\User;
use App\Services\Maintenance\MaintenanceService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use PDOException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MaintenanceMigrationManagementTest extends TestCase
{
    use RefreshDatabase;

    private string $password = 'migration-test-password';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        config([
            'maintenance.enabled' => true,
            'maintenance.password_hash' => Hash::make($this->password),
        ]);
    }

    public function test_status_lists_all_migrations_and_reports_executed_records(): void
    {
        $status = app(MaintenanceService::class)->migrationStatus();
        $fileCount = count(glob(database_path('migrations/*.php')) ?: []);

        $this->assertTrue($status['available']);
        $this->assertTrue($status['tracking_table_exists']);
        $this->assertSame($fileCount, $status['migration_files_count']);
        $this->assertSame($fileCount, $status['executed_count']);
        $this->assertSame(0, $status['pending_count']);
        $this->assertSame(0, $status['missing_file_count']);
        $this->assertSame('executed', $status['migrations'][0]['status']);
    }

    public function test_status_reports_one_and_multiple_pending_migrations(): void
    {
        $migrationNames = DB::table('migrations')
            ->orderBy('migration')
            ->limit(2)
            ->pluck('migration');

        $this->assertCount(2, $migrationNames);

        DB::table('migrations')->where('migration', $migrationNames[0])->delete();
        $onePending = app(MaintenanceService::class)->migrationStatus();
        $this->assertSame(1, $onePending['pending_count']);

        DB::table('migrations')->where('migration', $migrationNames[1])->delete();
        $multiplePending = app(MaintenanceService::class)->migrationStatus();
        $this->assertSame(2, $multiplePending['pending_count']);
    }

    public function test_status_reports_records_with_missing_migration_files(): void
    {
        DB::table('migrations')->insert([
            'migration' => '2020_01_01_000000_removed_production_migration',
            'batch' => 999,
        ]);

        $status = app(MaintenanceService::class)->migrationStatus();
        $missing = collect($status['migrations'])->firstWhere(
            'name',
            '2020_01_01_000000_removed_production_migration',
        );

        $this->assertSame(1, $status['missing_file_count']);
        $this->assertSame('missing_file', $missing['status']);
        $this->assertSame(999, $missing['batch']);
    }

    public function test_missing_tracking_table_is_pending_but_existing_schema_blocks_initial_run(): void
    {
        Schema::drop('migrations');

        $status = app(MaintenanceService::class)->migrationStatus();

        $this->assertTrue($status['available']);
        $this->assertFalse($status['tracking_table_exists']);
        $this->assertSame($status['migration_files_count'], $status['pending_count']);
        $this->assertFalse($status['database_ready']);
        $this->assertFalse($status['can_run']);
        $this->assertNotNull($status['warning']);
    }

    public function test_empty_database_allows_a_safe_initial_migration_run(): void
    {
        Schema::disableForeignKeyConstraints();
        foreach (Schema::getTableListing() as $table) {
            Schema::dropIfExists($table);
        }
        Schema::enableForeignKeyConstraints();

        $status = app(MaintenanceService::class)->migrationStatus();

        $this->assertTrue($status['available']);
        $this->assertFalse($status['tracking_table_exists']);
        $this->assertTrue($status['database_ready']);
        $this->assertTrue($status['can_run']);
        $this->assertSame($status['migration_files_count'], $status['pending_count']);
    }

    public function test_database_connection_errors_are_not_reported_as_pending_migrations(): void
    {
        DB::shouldReceive('connection')
            ->once()
            ->andThrow(new PDOException('SQLSTATE[HY000] [2002] Connection refused'));

        try {
            $status = app(MaintenanceService::class)->migrationStatus();
        } finally {
            DB::clearResolvedInstance('db');
        }

        $this->assertFalse($status['available']);
        $this->assertFalse($status['database_connected']);
        $this->assertNull($status['tracking_table_exists']);
        $this->assertNull($status['pending_count']);
        $this->assertSame('error', $status['migrations'][0]['status']);
        $this->assertStringContainsString('Connection refused', $status['database_error']);
    }

    public function test_run_migrations_returns_up_to_date_without_calling_artisan(): void
    {
        Artisan::shouldReceive('call')->never();

        $result = app(MaintenanceService::class)->runMigrations();

        $this->assertTrue($result['success']);
        $this->assertSame(
            'Your database is up to date. There are no pending migrations.',
            $result['output'],
        );
    }

    public function test_opening_migration_status_page_never_runs_artisan(): void
    {
        Artisan::shouldReceive('call')->never();

        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole(Role::findByName('Super Administrator'));

        $this->actingAs($user)
            ->get(route('maintenance.migrations.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Maintenance/Migrations')
                ->where('status.available', true));
    }

    public function test_run_migrations_executes_only_pending_and_refreshes_status(): void
    {
        $pendingName = DB::table('migrations')->orderBy('migration')->value('migration');
        DB::table('migrations')->where('migration', $pendingName)->delete();

        Artisan::shouldReceive('call')
            ->once()
            ->with('migrate', ['--force' => true])
            ->andReturnUsing(function () use ($pendingName) {
                DB::table('migrations')->insert([
                    'migration' => $pendingName,
                    'batch' => 999,
                ]);

                return 0;
            });
        Artisan::shouldReceive('output')->once()->andReturn("Migrated: {$pendingName}");

        $service = app(MaintenanceService::class);
        $result = $service->runMigrations();

        $this->assertTrue($result['success']);
        $this->assertStringContainsString($pendingName, $result['output']);
        $this->assertSame(0, $service->migrationStatus()['pending_count']);
    }

    public function test_failed_migration_returns_artisan_output(): void
    {
        $pendingName = DB::table('migrations')->orderBy('migration')->value('migration');
        DB::table('migrations')->where('migration', $pendingName)->delete();

        Artisan::shouldReceive('call')
            ->once()
            ->with('migrate', ['--force' => true])
            ->andReturn(1);
        Artisan::shouldReceive('output')->once()->andReturn('Migration failed: table already exists.');

        $result = app(MaintenanceService::class)->runMigrations();

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('Migration failed', $result['output']);
    }

    public function test_cache_lock_prevents_overlapping_operations(): void
    {
        Cache::flush();
        $first = new MaintenanceService;
        $second = new MaintenanceService;

        $this->assertNull($first->acquireLock());
        $this->assertSame(600, $second->acquireLock());

        $first->releaseLock();
        $this->assertNull($second->acquireLock());
        $second->releaseLock();
    }

    public function test_operation_audit_records_actor_result_and_start_and_completion(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $result = app(MaintenanceService::class)->withLock(
            'migrations.run',
            null,
            fn () => ['success' => true, 'output' => "Migrated:\nexample"],
        );

        $log = MaintenanceLog::where('action', 'migrations.run')->latest()->first();

        $this->assertTrue($result['success']);
        $this->assertNotNull($log);
        $this->assertSame($user->id, $log->user_id);
        $this->assertTrue($log->success);
        $this->assertNotNull($log->started_at);
        $this->assertNotNull($log->completed_at);
        $this->assertStringContainsString("Migrated:\nexample", $log->output);
    }

    public function test_non_super_admin_cannot_post_to_migration_or_seeder_endpoints(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole(Role::findByName('Teacher'));

        $this->actingAs($user)
            ->post(route('maintenance.migrations.run'))
            ->assertForbidden();

        $this->actingAs($user)
            ->post(route('maintenance.seeders.run'), ['slug' => 'roles-and-permissions'])
            ->assertForbidden();
    }

    public function test_failed_approved_seeder_is_recorded_with_its_class(): void
    {
        config([
            'maintenance.seeders.test-missing' => [
                'class' => 'Database\\Seeders\\MissingTestSeeder',
                'description' => 'Missing test seeder.',
            ],
        ]);

        $result = app(MaintenanceService::class)->withLock(
            'seeders.run',
            'test-missing',
            fn () => app(MaintenanceService::class)->runSeeder('test-missing'),
        );

        $log = MaintenanceLog::where('action', 'seeders.run')->latest()->first();

        $this->assertFalse($result['success']);
        $this->assertNotNull($log);
        $this->assertSame('test-missing', $log->target);
        $this->assertFalse($log->success);
        $this->assertStringContainsString('registered seeder class is invalid', $log->output);
        $this->assertStringContainsString('Database\\Seeders\\MissingTestSeeder', $log->output);
    }

    public function test_seeder_command_failure_records_console_output(): void
    {
        Artisan::shouldReceive('call')
            ->once()
            ->with('db:seed', [
                '--class' => RolesAndPermissionsSeeder::class,
                '--force' => true,
            ])
            ->andReturn(1);
        Artisan::shouldReceive('output')->once()->andReturn('Seeder failed: constraint violation.');

        $service = app(MaintenanceService::class);
        $result = $service->withLock(
            'seeders.run',
            'roles-and-permissions',
            fn () => $service->runSeeder('roles-and-permissions'),
        );
        $log = MaintenanceLog::where('action', 'seeders.run')->latest()->first();

        $this->assertFalse($result['success']);
        $this->assertNotNull($log);
        $this->assertFalse($log->success);
        $this->assertStringContainsString(RolesAndPermissionsSeeder::class, $log->output);
        $this->assertStringContainsString('Seeder failed: constraint violation.', $log->output);
    }

    public function test_seeder_group_records_each_members_result(): void
    {
        config([
            'maintenance.seeders.test-missing' => [
                'class' => 'Database\\Seeders\\MissingTestSeeder',
                'description' => 'Missing test seeder.',
            ],
            'maintenance.seeder_groups.test-group' => [
                'description' => 'Test group.',
                'seeders' => ['roles-and-permissions', 'test-missing'],
            ],
        ]);
        Artisan::shouldReceive('call')
            ->once()
            ->with('db:seed', [
                '--class' => RolesAndPermissionsSeeder::class,
                '--force' => true,
            ])
            ->andReturn(0);
        Artisan::shouldReceive('output')->once()->andReturn('Seeder completed.');

        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(Role::findByName('Super Administrator'));
        $this->actingAs($admin)
            ->withSession([
                MaintenanceService::REAUTH_SESSION_KEY => now()->addMinute()->timestamp,
            ])
            ->post(route('maintenance.seeders.run'), ['group' => 'test-group'])
            ->assertRedirect()
            ->assertSessionHas('error');

        $log = MaintenanceLog::where('action', 'seeders.group')->latest()->first();

        $this->assertNotNull($log);
        $this->assertFalse($log->success);
        $this->assertStringContainsString('roles-and-permissions [success]', $log->output);
        $this->assertStringContainsString('test-missing [failure]', $log->output);
        $this->assertStringContainsString(RolesAndPermissionsSeeder::class, $log->output);
    }

    public function test_artisan_output_keeps_lines_and_redacts_secrets_and_stack_traces(): void
    {
        $output = app(MaintenanceService::class)->sanitize(
            "DB_PASSWORD=not-for-display\nMigrated: example\nStack trace:\n#0 /home/user/app/file.php",
        );

        $this->assertStringContainsString('Migrated: example', $output);
        $this->assertStringContainsString("\n", $output);
        $this->assertStringContainsString('DB_PASSWORD=[redacted]', $output);
        $this->assertStringNotContainsString('not-for-display', $output);
        $this->assertStringNotContainsString('Stack trace', $output);
        $this->assertStringNotContainsString('/home/user', $output);
    }
}
