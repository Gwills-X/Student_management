<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmploymentApplication extends Model
{
    use HasFactory;

    public const STATUSES = ['Pending', 'Under Review', 'Approved', 'Rejected', 'Withdrawn'];

    protected $fillable = [
        'applicant_user_id',
        'application_number',
        'position_applied_for',
        'department',
        'application_date',
        'status',
        'notes',
        'decision_remarks',
        'decision_by',
        'decision_at',
        'converted_employee_id',
        'converted_at',
        'converted_by',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'application_date' => 'date',
            'decision_at' => 'datetime',
            'converted_at' => 'datetime',
        ];
    }

    public function applicant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applicant_user_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'converted_employee_id');
    }

    public function decisionBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decision_by');
    }

    public function convertedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'converted_by');
    }

    public function isConverted(): bool
    {
        return $this->converted_at !== null || $this->converted_employee_id !== null;
    }
}
