<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * School tables whose records should be deleted.
     *
     * Their table structures remain untouched.
     */
    private array $schoolTables = [
        // Student records
        'student_documents',
        'student_transfer_histories',
        'student_status_histories',
        'student_enrolments',
        'students',

        // Admission records
        'admission_status_histories',
        'admission_documents',
        'admission_assessments',
        'admission_applications',

        // Employment records
        'employment_applications',
        'employee_documents',
        'employees',
        'employee_sequences',
        'employee_categories',

        // Academic records
        'class_subjects',
        'education_stage_subject',
        'subjects',
        'classes',
        'class_levels',
        'education_stages',
        'academic_terms',
        'academic_sessions',

        // Number sequences
        'admission_sequences',
        'application_sequences',
    ];

    /**
     * ID of the Super Administrator account to preserve.
     */
    private int $preserveUserId = 1;

    public function up(): void
    {
        /*
         * Explicit confirmation prevents accidental execution.
         */
        if (
            getenv('SCHOOL_RESET_CONFIRM')
            !== 'YES_DELETE_ALL_SCHOOL_DATA'
        ) {
            throw new RuntimeException(
                'Reset blocked. Set SCHOOL_RESET_CONFIRM=YES_DELETE_ALL_SCHOOL_DATA in your environment.'
            );
        }

        if (DB::getDriverName() !== 'mysql') {
            throw new RuntimeException(
                'This migration supports MySQL only.'
            );
        }

        /*
         * Verify the Super Administrator account exists.
         */
        if (
            ! DB::table('users')
                ->where('id', $this->preserveUserId)
                ->exists()
        ) {
            throw new RuntimeException(
                'Super Administrator account ID 1 was not found.'
            );
        }

        /*
         * Verify the exact Super Administrator role.
         */
        $role = DB::table('roles')
            ->where('name', 'Super Administrator')
            ->where('guard_name', 'web')
            ->first();

        if (! $role) {
            throw new RuntimeException(
                'Super Administrator role was not found.'
            );
        }

        $hasRole = DB::table('model_has_roles')
            ->where('role_id', $role->id)
            ->where('model_type', 'App\\Models\\User')
            ->where('model_id', $this->preserveUserId)
            ->exists();

        if (! $hasRole) {
            throw new RuntimeException(
                'The account selected for preservation does not have the Super Administrator role.'
            );
        }

        /*
         * Verify all expected tables exist before deleting anything.
         */
        $existingTables = collect(DB::select('SHOW TABLES'))
            ->map(fn ($row) => array_values((array) $row)[0])
            ->all();

        foreach ($this->schoolTables as $table) {
            if (! in_array($table, $existingTables, true)) {
                throw new RuntimeException(
                    "Required table {$table} does not exist."
                );
            }
        }

        /*
         * Verify maintenance_logs exists before using it.
         */
        if (! in_array('maintenance_logs', $existingTables, true)) {
            throw new RuntimeException(
                'Required table maintenance_logs does not exist.'
            );
        }

        /*
         * Disable foreign-key checks temporarily.
         * Table structures are never modified.
         */
        DB::statement('SET FOREIGN_KEY_CHECKS = 0');

        try {
            DB::transaction(function () use ($role) {

                /*
                 * Delete school records only.
                 */
                foreach ($this->schoolTables as $table) {
                    DB::table($table)->delete();
                }

                /*
                 * Preserve maintenance history but remove references
                 * to user accounts that are about to be deleted.
                 */
                DB::table('maintenance_logs')
                    ->where('user_id', '<>', $this->preserveUserId)
                    ->update(['user_id' => null]);

                /*
                 * Delete all other user accounts.
                 */
                DB::table('users')
                    ->where('id', '<>', $this->preserveUserId)
                    ->delete();

                /*
                 * Remove role assignments belonging to deleted users
                 * and any other model types.
                 */
                DB::table('model_has_roles')
                    ->where(function ($query) {
                        $query
                            ->where(
                                'model_type',
                                '<>',
                                'App\\Models\\User'
                            )
                            ->orWhere(
                                'model_id',
                                '<>',
                                $this->preserveUserId
                            );
                    })
                    ->delete();

                /*
                 * Preserve the Super Administrator's direct permissions.
                 */
                DB::table('model_has_permissions')
                    ->where(function ($query) {
                        $query
                            ->where(
                                'model_type',
                                '<>',
                                'App\\Models\\User'
                            )
                            ->orWhere(
                                'model_id',
                                '<>',
                                $this->preserveUserId
                            );
                    })
                    ->delete();

                /*
                 * Verify exactly one user remains.
                 */
                if (DB::table('users')->count() !== 1) {
                    throw new RuntimeException(
                        'Reset verification failed: expected exactly one user.'
                    );
                }

                if (
                    ! DB::table('users')
                        ->where('id', $this->preserveUserId)
                        ->exists()
                ) {
                    throw new RuntimeException(
                        'The Super Administrator account is missing.'
                    );
                }

                /*
                 * Verify school tables are empty.
                 */
                foreach ($this->schoolTables as $table) {
                    if (DB::table($table)->exists()) {
                        throw new RuntimeException(
                            "Reset verification failed: {$table} still contains records."
                        );
                    }
                }

                /*
                 * Verify the Super Administrator role remains assigned.
                 */
                if (
                    ! DB::table('model_has_roles')
                        ->where('role_id', $role->id)
                        ->where('model_type', 'App\\Models\\User')
                        ->where('model_id', $this->preserveUserId)
                        ->exists()
                ) {
                    throw new RuntimeException(
                        'The Super Administrator role assignment was lost.'
                    );
                }
            });
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    /**
     * This destructive reset cannot be reversed automatically.
     */
    public function down(): void
    {
        throw new RuntimeException(
            'This migration cannot be reversed. Restore a database backup if necessary.'
        );
    }
};
