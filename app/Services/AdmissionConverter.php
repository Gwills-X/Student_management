<?php

namespace App\Services;

use App\Models\AdmissionApplication;
use App\Models\Student;
use App\Models\StudentStatusHistory;
use App\Models\SchoolClass;
use App\Services\StudentEnrolmentService;
use App\Services\TemporaryCredentialGenerator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class AdmissionConverter
{
    public static function convert(AdmissionApplication $application, $staff, ?array $placement = null): Student
    {
        return DB::transaction(function () use ($application, $staff, $placement) {
            $application = AdmissionApplication::whereKey($application->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($application->status !== 'Approved') {
                throw new RuntimeException('Only approved applications can be converted.');
            }

            if ($application->isConverted()) {
                throw new RuntimeException('This application has already been converted.');
            }

            $existingStudent = Student::where('admission_application_id', $application->id)->first();
            if ($existingStudent) {
                throw new RuntimeException('A student record already exists for this application.');
            }

            $applicant = $application->applicant()->lockForUpdate()->first();
            if (! $applicant || ! $applicant->is_active) {
                throw new RuntimeException('The applicant account is unavailable.');
            }

            $sessionId = (int) ($placement['academic_session_id'] ?? $application->academic_session_id);
            $classId = (int) ($placement['class_id'] ?? 0);
            $class = SchoolClass::whereKey($classId)
                ->where('academic_session_id', $sessionId)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if (! $class) {
                $class = SchoolClass::where('academic_session_id', $sessionId)
                    ->where('class_level_id', $application->class_level_id)
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->first();
            }

            if (! $class) {
                throw new RuntimeException('A valid active class is required to admit this applicant.');
            }

            $admissionNumber = AdmissionNumberGenerator::admissionNumber();
            $generatedPassword = null;

            if (! $applicant->has_login_credentials) {
                $generatedPassword = TemporaryCredentialGenerator::password();
                $applicant->update([
                    'username' => TemporaryCredentialGenerator::studentUsername($admissionNumber),
                    'password' => Hash::make($generatedPassword),
                    'is_active' => true,
                    'has_login_credentials' => true,
                    'must_change_password' => true,
                    'password_changed_at' => null,
                ]);
            }

            $applicant->syncRoles(['Student']);

            $student = Student::create([
                'admission_number' => $admissionNumber,
                'user_id' => $applicant->id,
                'academic_session_id' => $application->academic_session_id,
                'education_stage_id' => $application->education_stage_id,
                'class_level_id' => $application->class_level_id,
                'admission_application_id' => $application->id,
                'admission_date' => now()->toDateString(),
                'status' => 'Active',

                // Stage 5: copy biodata from the application. The application
                // itself is never modified and remains the historical record.
                'date_of_birth' => $application->date_of_birth,
                'gender' => $application->gender,
                'nationality' => $application->nationality,
                'state_of_origin' => $application->state_of_origin,
                'lga' => $application->lga,
                'residential_address' => $application->residential_address,
                'phone_number' => $application->phone_number,
                'guardian_name' => $application->guardian_name,
                'guardian_relationship' => $application->guardian_relationship,
                'guardian_phone' => $application->guardian_phone,
                'guardian_email' => $application->guardian_email,
                'guardian_address' => $application->guardian_address,
                'emergency_contact_name' => $application->guardian_name,
                'emergency_contact_phone' => $application->guardian_phone,
                'emergency_contact_relationship' => $application->guardian_relationship,
                'created_by' => $staff->id,
            ]);

            app(StudentEnrolmentService::class)->enrol($student, [
                'academic_session_id' => $sessionId,
                'class_id' => $class->id,
                'enrolment_date' => now()->toDateString(),
                'remarks' => "Initial enrolment from admission application {$application->application_number}.",
                'enrolled_by' => $staff->id,
            ]);

            // Stage 5 rule: admission conversion and class enrolment are kept
            // logically distinct. The initial actual-class placement is created
            // through StudentEnrolmentService by authorised personnel, not here.
            StudentStatusHistory::create([
                'student_id' => $student->id,
                'from_status' => null,
                'to_status' => 'Active',
                'remarks' => "Converted from admission application {$application->application_number}.",
                'changed_by' => $staff->id,
                'changed_at' => now(),
            ]);

            $application->update([
                'converted_student_id' => $student->id,
                'converted_at' => now(),
                'converted_by' => $staff->id,
                'updated_by' => $staff->id,
            ]);

            if ($generatedPassword) {
                $student->setAttribute('temporary_password', $generatedPassword);
                $student->setAttribute('generated_username', $applicant->username);
            }

            return $student;
        });
    }
}
