<?php

use App\Http\Controllers\AcademicSessionController;
use App\Http\Controllers\AcademicStructureController;
use App\Http\Controllers\AcademicTermController;
use App\Http\Controllers\AdmissionAssessmentController;
use App\Http\Controllers\AdmissionController;
use App\Http\Controllers\AdmissionDocumentController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\ClassSubjectController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmployeeAccountController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\EmployeeDocumentController;
use App\Http\Controllers\EmploymentApplicationController;
use App\Http\Controllers\SchoolClassController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\StudentDocumentController;
use App\Http\Controllers\SubjectController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\Maintenance\CacheController;
use App\Http\Controllers\Maintenance\DashboardController as MaintenanceDashboardController;
use App\Http\Controllers\Maintenance\HistoryController;
use App\Http\Controllers\Maintenance\MigrationController;
use App\Http\Controllers\Maintenance\OptimizationController;
use App\Http\Controllers\Maintenance\ReauthController;
use App\Http\Controllers\Maintenance\SeederController;
use App\Http\Controllers\Maintenance\StorageController;
use App\Http\Middleware\EnsureSuperAdmin;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes — School Management System
|--------------------------------------------------------------------------
|
| Stage 1: Foundation & Authentication
| Stage 2: Employee Management & User Administration
| Stage 3: Academic Structure & Configuration
|
*/

// ── Guest-only routes ──────────────────────────────────────────────────────
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.attempt');
});

// ── Authenticated routes ───────────────────────────────────────────────────
Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/password/change', [LoginController::class, 'changePassword'])->name('password.change');
    Route::put('/password/change', [LoginController::class, 'updatePassword'])->name('password.update');

    // ── Employee Management (Stage 2) ──────────────────────────────────────
    Route::get('/employees', [EmployeeController::class, 'index'])->name('employees.index');
    Route::get('/employees/create', [EmployeeController::class, 'create'])->name('employees.create');
    Route::post('/employees', [EmployeeController::class, 'store'])->name('employees.store');
    Route::get('/employees/{employee}', [EmployeeController::class, 'show'])->name('employees.show');
    Route::get('/employees/{employee}/edit', [EmployeeController::class, 'edit'])->name('employees.edit');
    Route::post('/employees/{employee}', [EmployeeController::class, 'update'])->name('employees.update');
    Route::delete('/employees/{employee}', [EmployeeController::class, 'destroy'])->name('employees.destroy');
    Route::patch('/employees/{employee}/status', [EmployeeController::class, 'updateStatus'])->name('employees.status.update');

    // ── Employee Account Management (Stage 2) ──────────────────────────────
    Route::post('/employees/{employee}/account', [EmployeeAccountController::class, 'store'])->name('employees.account.store');
    Route::post('/employees/{employee}/account/link', [EmployeeAccountController::class, 'link'])->name('employees.account.link');
    Route::delete('/employees/{employee}/account/unlink', [EmployeeAccountController::class, 'unlink'])->name('employees.account.unlink');
    Route::patch('/employees/{employee}/account/toggle-active', [EmployeeAccountController::class, 'toggleActive'])->name('employees.account.toggle-active');
    Route::post('/employees/{employee}/account/reset-password', [EmployeeAccountController::class, 'resetPassword'])->name('employees.account.reset-password');

    // ── Employment Applications (Stage 2) ─────────────────────────────────
    Route::get('/employment-applications', [EmploymentApplicationController::class, 'index'])->name('employment-applications.index');
    Route::post('/employment-applications', [EmploymentApplicationController::class, 'store'])->name('employment-applications.store');
    Route::post('/employment-applications/person', [EmploymentApplicationController::class, 'storePerson'])->name('employment-applications.person.store');
    Route::patch('/employment-applications/{application}/status', [EmploymentApplicationController::class, 'updateStatus'])->name('employment-applications.status');
    Route::post('/employment-applications/{application}/convert', [EmploymentApplicationController::class, 'convert'])->name('employment-applications.convert');

    // ── Employee Documents (Stage 2) ───────────────────────────────────────
    Route::post('/employees/{employee}/documents', [EmployeeDocumentController::class, 'store'])->name('employees.documents.store');
    Route::get('/employees/{employee}/documents/{document}/download', [EmployeeDocumentController::class, 'download'])->name('employees.documents.download');
    Route::get('/employees/{employee}/documents/{document}/view', [EmployeeDocumentController::class, 'view'])->name('employees.documents.view');
    Route::delete('/employees/{employee}/documents/{document}', [EmployeeDocumentController::class, 'destroy'])->name('employees.documents.destroy');

    // ── User Administration (Stage 2) ──────────────────────────────────────
    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::get('/users/{user}', [UserController::class, 'show'])->name('users.show');
    Route::post('/users', [UserController::class, 'store'])->name('users.store');
    Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
    Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
    Route::patch('/users/{user}/toggle-status', [UserController::class, 'toggleStatus'])->name('users.toggle-status');
    Route::post('/users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password');
    Route::post('/users/{user}/employee/link', [UserController::class, 'linkEmployee'])->name('users.employee.link');

    // ── Academic Sessions & Terms (Stage 3) ────────────────────────────────
    Route::get('/academic/sessions', [AcademicSessionController::class, 'index'])->name('academic.sessions.index');
    Route::post('/academic/sessions', [AcademicSessionController::class, 'store'])->name('academic.sessions.store');
    Route::get('/academic/sessions/{session}', [AcademicSessionController::class, 'show'])->name('academic.sessions.show');
    Route::put('/academic/sessions/{session}', [AcademicSessionController::class, 'update'])->name('academic.sessions.update');
    Route::patch('/academic/sessions/{session}/make-current', [AcademicSessionController::class, 'makeCurrent'])->name('academic.sessions.make-current');
    Route::delete('/academic/sessions/{session}', [AcademicSessionController::class, 'destroy'])->name('academic.sessions.destroy');

    Route::post('/academic/sessions/{session}/terms', [AcademicTermController::class, 'store'])->name('academic.terms.store');
    Route::put('/academic/terms/{term}', [AcademicTermController::class, 'update'])->name('academic.terms.update');
    Route::patch('/academic/terms/{term}/make-current', [AcademicTermController::class, 'makeCurrent'])->name('academic.terms.make-current');
    Route::delete('/academic/terms/{term}', [AcademicTermController::class, 'destroy'])->name('academic.terms.destroy');

    // ── Education Stages & Class Levels (Stage 3) ──────────────────────────
    Route::get('/academic/structure', [AcademicStructureController::class, 'index'])->name('academic.structure.index');
    Route::post('/academic/stages', [AcademicStructureController::class, 'storeStage'])->name('academic.stages.store');
    Route::put('/academic/stages/{stage}', [AcademicStructureController::class, 'updateStage'])->name('academic.stages.update');
    Route::patch('/academic/stages/{stage}/toggle-status', [AcademicStructureController::class, 'toggleStageStatus'])->name('academic.stages.toggle-status');

    Route::post('/academic/levels', [AcademicStructureController::class, 'storeLevel'])->name('academic.levels.store');
    Route::put('/academic/levels/{level}', [AcademicStructureController::class, 'updateLevel'])->name('academic.levels.update');
    Route::patch('/academic/levels/{level}/toggle-status', [AcademicStructureController::class, 'toggleLevelStatus'])->name('academic.levels.toggle-status');

    // ── Classes & Arms (Stage 3) ───────────────────────────────────────────
    Route::get('/academic/classes', [SchoolClassController::class, 'index'])->name('academic.classes.index');
    Route::get('/academic/classes/create', [SchoolClassController::class, 'create'])->name('academic.classes.create');
    Route::post('/academic/classes', [SchoolClassController::class, 'store'])->name('academic.classes.store');
    Route::get('/academic/classes/{class}', [SchoolClassController::class, 'show'])->name('academic.classes.show');
    Route::put('/academic/classes/{class}', [SchoolClassController::class, 'update'])->name('academic.classes.update');
    Route::delete('/academic/classes/{class}', [SchoolClassController::class, 'destroy'])->name('academic.classes.destroy');

    // ── Subjects (Stage 3) ─────────────────────────────────────────────────
    Route::get('/academic/subjects', [SubjectController::class, 'index'])->name('academic.subjects.index');
    Route::post('/academic/subjects', [SubjectController::class, 'store'])->name('academic.subjects.store');
    Route::get('/academic/subjects/{subject}', [SubjectController::class, 'show'])->name('academic.subjects.show');
    Route::put('/academic/subjects/{subject}', [SubjectController::class, 'update'])->name('academic.subjects.update');
    Route::delete('/academic/subjects/{subject}', [SubjectController::class, 'destroy'])->name('academic.subjects.destroy');

    // ── Class-Subject Assignments (Stage 3) ────────────────────────────────
    Route::post('/academic/classes/{class}/subjects', [ClassSubjectController::class, 'store'])->name('academic.classes.subjects.store');
    Route::post('/academic/classes/{class}/subjects/bulk-sync', [ClassSubjectController::class, 'bulkSync'])->name('academic.classes.subjects.bulk-sync');
    Route::delete('/academic/classes/{class}/subjects/{subject}', [ClassSubjectController::class, 'destroy'])->name('academic.classes.subjects.destroy');

    // ── Admission Management (Stage 4) ─────────────────────────────────────
    Route::get('/admissions', [AdmissionController::class, 'dashboard'])->name('admissions.dashboard');
    Route::get('/admissions/applications', [AdmissionController::class, 'index'])->name('admissions.index');
    Route::get('/admissions/applications/create', [AdmissionController::class, 'create'])->name('admissions.create');
    Route::post('/admissions/applicants', [AdmissionController::class, 'storeApplicant'])->name('admissions.applicants.store');
    Route::post('/admissions/applications', [AdmissionController::class, 'store'])->name('admissions.store');
    Route::get('/admissions/applications/{application}', [AdmissionController::class, 'show'])->name('admissions.show');
    Route::patch('/admissions/applications/{application}/status', [AdmissionController::class, 'changeStatus'])->name('admissions.status');
    Route::post('/admissions/applications/{application}/convert', [AdmissionController::class, 'convert'])->name('admissions.convert');
    Route::post('/admissions/bulk-convert', [AdmissionController::class, 'bulkConvert'])->name('admissions.bulk-convert');

    Route::post('/admissions/applications/{application}/assessments', [AdmissionAssessmentController::class, 'store'])->name('admissions.assessments.store');
    Route::delete('/admissions/applications/{application}/assessments/{assessment}', [AdmissionAssessmentController::class, 'destroy'])->name('admissions.assessments.destroy');

    Route::post('/admissions/applications/{application}/documents', [AdmissionDocumentController::class, 'store'])->name('admissions.documents.store');
    Route::post('/admissions/applications/{application}/documents/{document}/replace', [AdmissionDocumentController::class, 'replace'])->name('admissions.documents.replace');
    Route::get('/admissions/applications/{application}/documents/{document}/view', [AdmissionDocumentController::class, 'view'])->name('admissions.documents.view');
    Route::get('/admissions/applications/{application}/documents/{document}/download', [AdmissionDocumentController::class, 'download'])->name('admissions.documents.download');
    Route::delete('/admissions/applications/{application}/documents/{document}', [AdmissionDocumentController::class, 'destroy'])->name('admissions.documents.destroy');

    // ── Student Management (Stage 5) ─────────────────────────────────────
    Route::get('/students', [StudentController::class, 'index'])->name('students.index');
    Route::get('/students/progression', [StudentController::class, 'progression'])->name('students.progression');
    Route::post('/students/progression/bulk', [StudentController::class, 'bulkProgress'])->name('students.progression.bulk');
    Route::get('/my-student-profile', [StudentController::class, 'myProfile'])->name('students.my-profile');

    Route::get('/students/{student}', [StudentController::class, 'show'])->name('students.show');
    Route::get('/students/{student}/edit', [StudentController::class, 'edit'])->name('students.edit');
    Route::put('/students/{student}', [StudentController::class, 'update'])->name('students.update');
    Route::patch('/students/{student}/status', [StudentController::class, 'changeStatus'])->name('students.status.update');
    Route::post('/students/{student}/enrol', [StudentController::class, 'enrol'])->name('students.enrol');
    Route::post('/students/{student}/transfer', [StudentController::class, 'transfer'])->name('students.transfer');

    // ── Student Documents (Stage 5) ─────────────────────────────────────
    Route::post('/students/{student}/documents', [StudentDocumentController::class, 'store'])->name('students.documents.store');
    Route::get('/students/{student}/documents/{document}/view', [StudentDocumentController::class, 'view'])->name('students.documents.view');
    Route::get('/students/{student}/documents/{document}/download', [StudentDocumentController::class, 'download'])->name('students.documents.download');
    Route::delete('/students/{student}/documents/{document}', [StudentDocumentController::class, 'destroy'])->name('students.documents.destroy');

    // ── Class Student Lists (Stage 5) ─────────────────────────────────
    Route::get('/academic/classes/{class}/students', [StudentController::class, 'classList'])->name('academic.classes.students');
});

// ── Root redirect ──────────────────────────────────────────────────────────
// ── Root redirect ──────────────────────────────────────────────────
Route::redirect('/', '/dashboard');

// ── Application Admin Panel ───────────────────────────────────────
// The general admin panel is Super Administrator-only. Maintenance
// operations remain behind their additional configuration and re-auth gates. thank you
Route::middleware(['auth', EnsureSuperAdmin::class])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::redirect('/', '/admin/dashboard')->name('index');

        Route::get('/dashboard', [MaintenanceDashboardController::class, 'admin'])
            ->name('dashboard');

        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
        Route::patch('/users/{user}/toggle-status', [UserController::class, 'toggleStatus'])
            ->name('users.toggle-status');
        Route::post('/users/{user}/reset-password', [UserController::class, 'resetPassword'])
            ->name('users.reset-password');
        Route::post('/users/{user}/employee/link', [UserController::class, 'linkEmployee'])
            ->name('users.employee.link');
    });

// ── Production Deployment & Maintenance Panel ─────────────────────
// Restricted to authenticated Super Administrators. Every mutating
// operation is POST-only (CSRF protected), rate limited, lock-guarded
// and requires a fresh deployment-password re-authentication. All
// commands come from server-side allowlists (config/maintenance.php).
Route::middleware(['auth', \App\Http\Middleware\EnsureMaintenanceAccess::class, \App\Http\Middleware\ThrottleMaintenance::class])
    ->prefix('admin/maintenance')
    ->name('maintenance.')
    ->group(function () {

        Route::get('/reauthenticate', [ReauthController::class, 'create'])->name('reauth');
        Route::post('/reauthenticate', [ReauthController::class, 'store'])->name('reauth.attempt');

        Route::get('/', [MaintenanceDashboardController::class, 'index'])->name('dashboard');
        Route::get('/diagnostics', [MaintenanceDashboardController::class, 'diagnostics'])->name('diagnostics');

        Route::get('/migrations', [MigrationController::class, 'index'])->name('migrations.index');
        // GET + POST share the same URL: GET renders confirmation, POST executes.
        Route::get('/migrations/run', [MigrationController::class, 'confirm']);
        Route::post('/migrations/run', [MigrationController::class, 'run'])->name('migrations.run');

        Route::get('/seeders', [SeederController::class, 'index'])->name('seeders.index');
        Route::get('/seeders/run', [SeederController::class, 'confirm']);
        Route::post('/seeders/run', [SeederController::class, 'run'])->name('seeders.run');

        Route::get('/cache', [CacheController::class, 'index'])->name('cache.index');
        Route::get('/cache/clear', [CacheController::class, 'confirmClear']);
        Route::post('/cache/clear', [CacheController::class, 'clear'])->name('cache.clear');
        Route::get('/cache/rebuild', [CacheController::class, 'confirmRebuild']);
        Route::post('/cache/rebuild', [CacheController::class, 'rebuild'])->name('cache.rebuild');

        Route::get('/storage', [StorageController::class, 'index'])->name('storage.index');
        Route::get('/storage/link', [StorageController::class, 'confirm']);
        Route::post('/storage/link', [StorageController::class, 'link'])->name('storage.link');

        Route::get('/optimization', [OptimizationController::class, 'index'])->name('optimization.index');
        Route::get('/optimization/run', [OptimizationController::class, 'confirm']);
        Route::post('/optimization/run', [OptimizationController::class, 'run'])->name('optimization.run');

        Route::get('/history', [HistoryController::class, 'index'])->name('history');
    });
