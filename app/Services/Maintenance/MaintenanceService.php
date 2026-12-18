<?php

namespace App\Services\Maintenance;

use App\Models\MaintenanceLog;
use Illuminate\Contracts\Cache\Lock as CacheLock;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class MaintenanceService
{
    public const REAUTH_SESSION_KEY = 'maintenance.reauth_until';

    private ?CacheLock $operationLock = null;

    /**
     * Commands that must NEVER be runnable from this panel.
     */
    private const FORBIDDEN_COMMANDS = [
        'migrate:fresh',
        'migrate:refresh',
        'migrate:reset',
        'migrate:rollback',
        'db:wipe',
        'db:seed',
        'down',
        'app:down',
    ];

    // ── Re-authentication ────────────────────────────────────────────────

    public function verifyDeploymentPassword(?string $password): bool
    {
        $hash = (string) config('maintenance.password_hash');

        if ($hash === '' || ! $password) {
            return false;
        }

        return Hash::check($password, $hash);
    }

    public function grantReauth(): void
    {
        session()->put(
            self::REAUTH_SESSION_KEY,
            now()->addSeconds(
                (int) config('maintenance.reauth_lifetime', 900)
            )->timestamp,
        );
    }

    public function reauthValid(): bool
    {
        $until = session(self::REAUTH_SESSION_KEY);

        return is_numeric($until)
            && ((int) $until) >= now()->timestamp;
    }

    public function reauthError(): ?string
    {
        return $this->reauthValid()
            ? null
            : 'Re-authentication required. Enter the deployment maintenance password again.';
    }

    // ── Concurrency lock ─────────────────────────────────────────────────

    private function lockKey(): string
    {
        return 'maintenance:operation-lock';
    }

    public function acquireLock(): ?int
    {
        $seconds = (int) config('maintenance.lock_timeout', 120);

        $lock = Cache::lock($this->lockKey(), $seconds);

        if (! $lock->get()) {
            return $seconds;
        }

        $this->operationLock = $lock;

        return null;
    }

    public function releaseLock(): void
    {
        if (! $this->operationLock) {
            return;
        }

        try {
            if (! $this->operationLock->release()) {
                Log::warning(
                    'Maintenance operation lock was not released because it is no longer owned.'
                );
            }
        } catch (Throwable $e) {
            Log::warning('Maintenance operation lock release failed.', [
                'exception' => $e::class,
                'message' => $this->sanitize($e->getMessage()),
            ]);
        } finally {
            $this->operationLock = null;
        }
    }

    // ── Command execution ─────────────────────────────────────────────────

    public function runCommand(string $command, array $parameters = []): array
    {
        if (
            in_array($command, self::FORBIDDEN_COMMANDS, true)
            || str_starts_with($command, 'migrate:rollback')
        ) {
            return [
                'success' => false,
                'output' => 'This command is not permitted from the maintenance panel.',
            ];
        }

        try {
            $exitCode = Artisan::call($command, $parameters);
            $output = Artisan::output();

            return [
                'success' => $exitCode === 0,
                'output' => $this->sanitize($output),
            ];
        } catch (Throwable $e) {
            // Log the exception message as well as its class.
            // This makes the actual failure diagnosable.
            Log::error('Maintenance command failed: '.$command, [
                'exception' => $e::class,
                'message' => $this->sanitize($e->getMessage()),
            ]);

            $commandOutput = $this->sanitize(Artisan::output());
            $exceptionOutput = $this->sanitize($e->getMessage());

            return [
                'success' => false,
                'output' => trim(
                    ($commandOutput !== '' ? $commandOutput."\n\n" : '')
                    .'The command did not complete: '.$exceptionOutput,
                ),
            ];
        }
    }

    /**
     * Run pending migrations using migrate --force only.
     */
    public function runMigrations(): array
    {
        $status = $this->migrationStatus();

        if (! $status['available']) {
            return [
                'success' => false,
                'output' => $status['database_error']
                    ?? $status['error']
                    ?? 'Migration status is unavailable.',
            ];
        }

        if (! $status['database_ready']) {
            return [
                'success' => false,
                'output' => $status['warning']
                    ?? 'The database is not ready to run migrations safely.',
            ];
        }

        if ($status['pending_count'] === 0) {
            return [
                'success' => true,
                'output' => 'Your database is up to date. There are no pending migrations.',
            ];
        }

        return $this->runCommand('migrate', [
            '--force' => true,
        ]);
    }

    // ── Seeder execution ─────────────────────────────────────────────────

    public function runSeeder(string $slug): array
    {
        $registry = config('maintenance.seeders', []);

        if (! isset($registry[$slug])) {
            return [
                'success' => false,
                'output' => 'Unknown or unapproved seeder.',
            ];
        }

        $class = $registry[$slug]['class'] ?? null;

        if (
            ! $class
            || ! class_exists($class)
            || ! is_subclass_of(
                $class,
                \Illuminate\Database\Seeder::class
            )
        ) {
            return [
                'success' => false,
                'output' => 'Seeder class: '.($class ?: '[missing]')
                    ."\nThe registered seeder class is invalid on this deployment.",
                'class' => $class,
            ];
        }

        try {
            $exitCode = Artisan::call('db:seed', [
                '--class' => $class,
                '--force' => true,
            ]);

            return [
                'success' => $exitCode === 0,
                'output' => 'Seeder class: '.$class."\n"
                    .$this->sanitize(Artisan::output()),
                'class' => $class,
            ];
        } catch (Throwable $e) {
            Log::error('Maintenance seeder failed: '.$slug, [
                'exception' => $e::class,
                'message' => $this->sanitize($e->getMessage()),
            ]);

            $commandOutput = $this->sanitize(Artisan::output());
            $exceptionOutput = $this->sanitize($e->getMessage());

            return [
                'success' => false,
                'output' => trim(
                    ($commandOutput !== '' ? $commandOutput."\n\n" : '')
                    .'Seeder class: '.$class
                    ."\nThe seeder did not complete: ".$exceptionOutput
                ),
                'class' => $class,
            ];
        }
    }

    // ── Diagnostics ──────────────────────────────────────────────────────

    public function dashboardData(): array
    {
        $migrationStatus = $this->migrationStatus();

        return [
            'laravel_version' => app()->version(),
            'php_version' => PHP_VERSION,
            'environment' => app()->environment(),
            'debug_enabled' => (bool) config('app.debug'),
            'db_connected' => $migrationStatus['database_connected'],
            'database_error' => $migrationStatus['database_error']
                ?? $migrationStatus['error'],
            'migrations_table' => $migrationStatus['tracking_table_exists'],
            'storage_link' => $this->storageLinkStatus(),
            'build_manifest' => file_exists(
                public_path('build/manifest.json')
            ),
            'env_present' => file_exists(base_path('.env')),
            'app_key_set' => (bool) config('app.key'),
            'reauth_valid' => $this->reauthValid(),
            'writable_dirs' => $this->writableDirectories(),
            'seeders' => $this->seederRegistry(),
            'cache_actions' => array_keys(
                config('maintenance.cache_clear', [])
            ),
            'rebuild_actions' => array_keys(
                config('maintenance.cache_rebuild', [])
            ),
            'optimization_actions' => array_keys(
                config('maintenance.optimization', [])
            ),
            'recent_logs' => $this->recentLogs(),
        ];
    }

    public function migrationStatus(): array
    {
        $files = $this->migrationFiles();

        try {
            DB::connection()->getPdo();
        } catch (Throwable $e) {
            return $this->unavailableMigrationStatus(
                $files,
                false,
                $this->sanitize($e->getMessage()),
            );
        }

        try {
            $trackingTableExists = Schema::hasTable('migrations');
        } catch (Throwable $e) {
            return $this->unavailableMigrationStatus(
                $files,
                true,
                'Could not inspect the migration tracking table: '
                    .$this->sanitize($e->getMessage()),
            );
        }

        if (! $trackingTableExists) {
            try {
                $existingTables = Schema::getTableListing();
            } catch (Throwable $e) {
                return $this->unavailableMigrationStatus(
                    $files,
                    true,
                    'Could not inspect existing database tables: '
                        .$this->sanitize($e->getMessage()),
                );
            }

            $databaseIsEmpty = count($existingTables) === 0;

            $warning = $databaseIsEmpty
                ? null
                : 'The migrations table is missing, but this database already contains tables. Reconcile the migration history before proceeding.';

            return [
                'available' => true,
                'database_connected' => true,
                'database_error' => null,
                'error' => null,
                'warning' => $warning,
                'database_ready' => $databaseIsEmpty,
                'can_run' => $databaseIsEmpty && count($files) > 0,
                'tracking_table_exists' => false,
                'migration_files_count' => count($files),
                'executed_count' => 0,
                'pending_count' => count($files),
                'missing_file_count' => 0,
                'migrations' => array_map(
                    fn ($name) => [
                        'name' => $name,
                        'status' => 'pending',
                        'batch' => null,
                        'execution_info' => null,
                    ],
                    $files
                ),
            ];
        }

        try {
            $ran = DB::table('migrations')
                ->orderBy('batch')
                ->orderBy('id')
                ->get(['migration', 'batch']);
        } catch (Throwable $e) {
            return $this->unavailableMigrationStatus(
                $files,
                true,
                'Could not read migration history: '
                    .$this->sanitize($e->getMessage()),
                true,
            );
        }

        $ranByName = $ran->keyBy('migration');
        $fileNames = array_fill_keys($files, true);
        $migrations = [];

        foreach ($files as $name) {
            $record = $ranByName->get($name);

            $migrations[] = [
                'name' => $name,
                'status' => $record ? 'executed' : 'pending',
                'batch' => $record?->batch,
                'execution_info' => $record
                    ? 'Batch '.$record->batch
                    : null,
            ];
        }

        foreach ($ranByName as $name => $record) {
            if (! isset($fileNames[$name])) {
                $migrations[] = [
                    'name' => $name,
                    'status' => 'missing_file',
                    'batch' => $record->batch,
                    'execution_info' => 'Recorded in batch '
                        .$record->batch
                        .'; migration file is missing',
                ];
            }
        }

        $pendingCount = count(array_filter(
            $migrations,
            fn ($migration) => $migration['status'] === 'pending',
        ));

        $missingFileCount = count(array_filter(
            $migrations,
            fn ($migration) => $migration['status'] === 'missing_file',
        ));

        return [
            'available' => true,
            'database_connected' => true,
            'database_error' => null,
            'error' => null,
            'warning' => null,
            'database_ready' => true,
            'can_run' => $pendingCount > 0,
            'tracking_table_exists' => true,
            'migration_files_count' => count($files),
            'executed_count' => $ran->count(),
            'pending_count' => $pendingCount,
            'missing_file_count' => $missingFileCount,
            'migrations' => $migrations,
        ];
    }

    private function migrationFiles(): array
    {
        $files = glob(database_path('migrations/*.php')) ?: [];

        sort($files, SORT_STRING);

        return array_map(
            fn ($file) => basename($file, '.php'),
            $files
        );
    }

    private function unavailableMigrationStatus(
        array $files,
        bool $databaseConnected,
        string $message,
        bool $isError = false,
    ): array {
        return [
            'available' => false,
            'database_connected' => $databaseConnected,
            'database_error' => $databaseConnected ? null : $message,
            'error' => $isError || $databaseConnected ? $message : null,
            'warning' => null,
            'database_ready' => false,
            'can_run' => false,
            'tracking_table_exists' => null,
            'migration_files_count' => count($files),
            'executed_count' => null,
            'pending_count' => null,
            'missing_file_count' => null,
            'migrations' => array_map(
                fn ($name) => [
                    'name' => $name,
                    'status' => 'error',
                    'batch' => null,
                    'execution_info' => $message,
                ],
                $files
            ),
        ];
    }

    public function writableDirectories(): array
    {
        $dirs = [
            'storage/framework/cache',
            'storage/framework/sessions',
            'storage/framework/views',
            'storage/logs',
            'storage/app',
            'bootstrap/cache',
        ];

        return collect($dirs)->mapWithKeys(fn ($dir) => [
            $dir => is_dir(base_path($dir))
                && is_writable(base_path($dir)),
        ])->all();
    }

    public function storageLinkStatus(): array
    {
        $publicStorage = public_path('storage');

        $status = [
            'exists' => file_exists($publicStorage)
                || is_link($publicStorage),
            'is_link' => is_link($publicStorage),
            'is_dir' => is_dir($publicStorage)
                && ! is_link($publicStorage),
            'points_to' => null,
            'target_accessible' => false,
        ];

        if ($status['is_link']) {
            $status['points_to'] = readlink($publicStorage);
            $status['target_accessible'] = is_dir($publicStorage);
        } elseif ($status['is_dir']) {
            $status['target_accessible'] = true;
        }

        return $status;
    }

    public function seederRegistry(): array
    {
        return collect(config('maintenance.seeders', []))
            ->map(fn ($entry, $slug) => [
                'slug' => $slug,
                'class' => $entry['class'],
                'description' => $entry['description'] ?? '',
                'dangerous' => (bool) ($entry['dangerous'] ?? false),
                'class_valid' => class_exists($entry['class'])
                    && is_subclass_of(
                        $entry['class'],
                        \Illuminate\Database\Seeder::class
                    ),
            ])
            ->values()
            ->all();
    }

    public function seederGroups(): array
    {
        return collect(config('maintenance.seeder_groups', []))
            ->map(fn ($group, $slug) => [
                'slug' => $slug,
                'description' => $group['description'] ?? '',
                'seeders' => $group['seeders'] ?? [],
            ])
            ->values()
            ->all();
    }

    public function recentLogs(int $limit = 8): array
    {
        try {
            if (! Schema::hasTable('maintenance_logs')) {
                return [];
            }

            return MaintenanceLog::query()
                ->latest()
                ->limit($limit)
                ->get([
                    'id',
                    'username',
                    'action',
                    'target',
                    'success',
                    'created_at',
                ])
                ->toArray();
        } catch (Throwable $e) {
            Log::warning('Maintenance history could not be read.', [
                'exception' => $e::class,
                'message' => $this->sanitize($e->getMessage()),
            ]);

            return [];
        }
    }

    // ── Audit logging ─────────────────────────────────────────────────────

    public function record(
        string $action,
        bool $success,
        string $output,
        ?string $target = null
    ): void {
        $startedAt = now();
        $entry = $this->startAuditRecord(
            $action,
            $target,
            $startedAt
        );

        $this->completeAuditRecord(
            $entry,
            $action,
            $target,
            $success,
            $output,
            $startedAt,
            $startedAt,
        );
    }

    // ── Output sanitization ───────────────────────────────────────────────

    public function sanitize(?string $output): string
    {
        $output = (string) $output;

        $output = preg_replace(
            '/\b[A-Za-z0-9_\-]{40,}\b/',
            '[redacted]',
            $output
        );

        $output = preg_replace(
            '/(?<![A-Za-z0-9])(password|secret|api[_-]?key|token|authorization|credential)\b\s*([=:])\s*(?:"[^"]*"|\'[^\']*\'|\S+)/i',
            '$1$2[redacted]',
            $output
        );

        $basePath = base_path();

        if ($basePath) {
            $output = str_replace($basePath, '[app]', $output);
        }

        $output = preg_replace(
            '/(?:[A-Za-z]:\\\\|\/home\/|\/var\/www\/)\S+/i',
            '[path]',
            $output
        ) ?? $output;

        $output = preg_replace(
            '/(?:^|\n)(?:Stack trace:|#\d+\s).*/s',
            '',
            $output
        ) ?? $output;

        $output = trim($output);

        return Str::limit(
            $output,
            6000,
            "\n[output truncated]"
        );
    }

    // ── Small helpers ─────────────────────────────────────────────────────

    public function dbConnected(): bool
    {
        try {
            DB::connection()->getPdo();

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    public function migrationsTableExists(): bool
    {
        return Schema::hasTable('migrations');
    }

    public function withLock(
        string $action,
        ?string $target,
        callable $operation
    ): array {
        $busy = $this->acquireLock();

        if ($busy !== null) {
            return [
                'success' => false,
                'locked_out' => $busy,
                'output' => 'Another maintenance operation is currently running. Please wait a moment and try again.',
            ];
        }

        $startedAt = now();
        $audit = $this->startAuditRecord(
            $action,
            $target,
            $startedAt
        );

        try {
            $result = $operation();
        } catch (Throwable $e) {
            Log::error('Maintenance operation threw: '.$action, [
                'exception' => $e::class,
                'message' => $this->sanitize($e->getMessage()),
            ]);

            $result = [
                'success' => false,
                'output' => 'The operation did not complete due to an unexpected server error.',
            ];
        } finally {
            $this->releaseLock();
        }

        $this->completeAuditRecord(
            $audit,
            $action,
            $target,
            $result['success'] ?? false,
            $result['output'] ?? '',
            $startedAt,
            now(),
        );

        return $result;
    }

    private function startAuditRecord(
        string $action,
        ?string $target,
        $startedAt
    ): ?MaintenanceLog {
        try {
            if (! Schema::hasTable('maintenance_logs')) {
                return null;
            }

            $user = auth()->user();

            $attributes = [
                'user_id' => $user?->id,
                'username' => $user?->username,
                'action' => $action,
                'target' => $target,
                'success' => false,
                'output' => 'Operation in progress.',
                'ip_address' => request()?->ip(),
            ];

            if (Schema::hasColumn('maintenance_logs', 'started_at')) {
                $attributes['started_at'] = $startedAt;
            }

            return MaintenanceLog::create($attributes);
        } catch (Throwable $e) {
            Log::error(
                'Maintenance operation start could not be written to the audit table.',
                [
                    'action' => $action,
                    'exception' => $e::class,
                    'message' => $this->sanitize($e->getMessage()),
                ]
            );

            return null;
        }
    }

    private function completeAuditRecord(
        ?MaintenanceLog $entry,
        string $action,
        ?string $target,
        bool $success,
        string $output,
        $startedAt,
        $completedAt
    ): void {
        $result = $this->sanitize($output);

        $auditOutput = "Started at: {$startedAt->toIso8601String()}\n"
            ."Completed at: {$completedAt->toIso8601String()}\n"
            .'Result: '.($success ? 'success' : 'failure')."\n\n"
            .$result;

        try {
            if (! $entry && ! Schema::hasTable('maintenance_logs')) {
                Log::warning(
                    'Maintenance operation could not be persisted to the audit table.',
                    [
                        'action' => $action,
                        'target' => $target,
                        'success' => $success,
                    ]
                );

                return;
            }

            $entry ??= new MaintenanceLog;

            $entry->user_id = auth()->id();
            $entry->username = auth()->user()?->username;
            $entry->action = $action;
            $entry->target = $target;
            $entry->success = $success;
            $entry->output = $auditOutput;
            $entry->ip_address = request()?->ip();
            $entry->created_at ??= $startedAt;
            $entry->updated_at = $completedAt;

            if (Schema::hasColumn('maintenance_logs', 'started_at')) {
                $entry->started_at = $startedAt;
            }

            if (Schema::hasColumn('maintenance_logs', 'completed_at')) {
                $entry->completed_at = $completedAt;
            }

            $entry->save();
        } catch (Throwable $e) {
            Log::error(
                'Maintenance operation completion could not be written to the audit table.',
                [
                    'action' => $action,
                    'target' => $target,
                    'success' => $success,
                    'exception' => $e::class,
                    'message' => $this->sanitize($e->getMessage()),
                ]
            );
        }
    }
}
