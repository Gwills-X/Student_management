<?php

namespace App\Services;

use App\Models\ApplicationSequence;
use App\Models\EmploymentApplication;
use Illuminate\Support\Facades\DB;

class EmploymentApplicationNumberGenerator
{
    public static function generate(?int $year = null): string
    {
        $year = $year ?? (int) date('Y');

        return DB::transaction(function () use ($year) {
            $sequence = ApplicationSequence::where('year', $year)->lockForUpdate()->first();

            if (! $sequence) {
                $highest = EmploymentApplication::where('application_number', 'like', "EMP/{$year}/%")
                    ->get(['application_number'])
                    ->map(fn ($application) => (int) substr(strrchr($application->application_number, '/'), 1))
                    ->max();

                $sequence = ApplicationSequence::create([
                    'year' => $year,
                    'last_number' => (int) ($highest ?? 0),
                ]);
                $sequence = ApplicationSequence::where('year', $year)->lockForUpdate()->firstOrFail();
            }

            $sequence->last_number++;
            $sequence->save();

            return sprintf('EMP/%d/%04d', $year, $sequence->last_number);
        });
    }
}
