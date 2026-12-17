<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** Roles that represent lower-level school staff and require an employee record. */
    public const STAFF_ROLES = [
        'Principal',
        'Registrar',
        'Teacher',
        'Form Master',
        'Assistant Form Master',
    ];

    /** Roles that are intentionally allowed without an employee record. */
    public const INDEPENDENT_ACCOUNT_ROLES = [
        'Super Administrator',
        'Administrator',
        'Student',
        'Applicant',
    ];

    public const ADMINISTRATOR_ROLES = [
        'Super Administrator',
        'Administrator',
    ];

    public const MANAGEABLE_BY_ADMINISTRATOR_ROLES = [
        'Principal',
        'Registrar',
        'Teacher',
        'Form Master',
        'Assistant Form Master',
        'Student',
        'Applicant',
    ];

    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, HasRoles;

    /**
     * Mass-assignable attributes.
     */
    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'is_active',
        'must_change_password',
        'password_changed_at',
        'has_login_credentials',
    ];

    /**
     * Attributes excluded from JSON serialization.
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Attribute casts.
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password'          => 'hashed',
            'is_active'         => 'boolean',
            'must_change_password' => 'boolean',
            'password_changed_at' => 'datetime',
            'has_login_credentials' => 'boolean',
        ];
    }

    /**
     * Relationship: Linked employee record (if any).
     */
    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    public function admissionApplications(): HasMany
    {
        return $this->hasMany(AdmissionApplication::class, 'applicant_user_id');
    }

    public function employmentApplications(): HasMany
    {
        return $this->hasMany(EmploymentApplication::class, 'applicant_user_id');
    }

    public function student(): HasOne
    {
        return $this->hasOne(Student::class);
    }

    /**
     * Helper to check if this user is a Super Administrator.
     */
    public function isSuperAdmin(): bool
    {
        return $this->hasRole('Super Administrator');
    }

    public function isAdministrator(): bool
    {
        return $this->hasRole('Administrator');
    }

    /** Determine whether this account can be managed by the acting user. */
    public function canBeManagedBy(User $actor): bool
    {
        if ($actor->isSuperAdmin()) {
            return true;
        }

        if (! $actor->isAdministrator()) {
            return false;
        }

        return ! $this->hasAnyRole(self::ADMINISTRATOR_ROLES);
    }

    /** Determine whether the acting user may assign the requested role. */
    public function canAssignRole(User $actor, string $role): bool
    {
        if ($actor->isSuperAdmin()) {
            return true;
        }

        if (! $actor->isAdministrator()) {
            return false;
        }

        return in_array($role, self::MANAGEABLE_BY_ADMINISTRATOR_ROLES, true);
    }

    /** Determine whether this account has a staff role. */
    public function isStaffAccount(): bool
    {
        // Treat every assigned role as staff unless it is explicitly an
        // independent account role. This also protects newly-created roles.
        return $this->roles()
            ->whereNotIn('name', self::INDEPENDENT_ACCOUNT_ROLES)
            ->exists();
    }
}
