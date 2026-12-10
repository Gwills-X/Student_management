<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Audit record for maintenance panel operations.
 *
 * Never store: passwords, credentials, APP_KEY, full stack traces or
 * environment values in `output`. The MaintenanceService sanitizes output
 * before persisting it.
 */
class MaintenanceLog extends Model
{
    protected $fillable = [
        'user_id',
        'username',
        'action',
        'target',
        'success',
        'output',
        'ip_address',
        'started_at',
        'completed_at',
    ];

    protected $casts = [
        'success' => 'boolean',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];
}
