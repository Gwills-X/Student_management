# School Management System - Employee Account and Optimization Fixes

## Employee account policy

- Employee registration now creates only the employee record. It no longer creates a user/login account in the same form.
- Staff login accounts are created from the saved employee profile and are linked to that employee in a database transaction.
- The employee account creation endpoint accepts staff roles only.
- User administration cannot create a standalone staff account or assign a staff role to an account that is not linked to an employee.
- The username authentication provider rejects active staff-role accounts that have no employee relationship. This check is server-side and still applies when a password is reset.
- New admission-applicant accounts receive an `Applicant` role. Successful admission conversion changes the role to `Student`.
- Student and Applicant roles remain independent of the employee relationship. Existing role-less applicant accounts are not rejected by this change, preserving the previous applicant login flow.
- Unlinking a staff account deactivates the user before removing the employee link. The user record is preserved.
- Student and applicant accounts cannot be linked to an employee record.

## Existing data review after deployment

The application does not delete or automatically rewrite existing users. Review the User Accounts page and filter for standalone accounts. For each existing staff-role account without an employee:

1. Register the employee record if the person is genuinely employed.
2. Link the existing user account from that employee profile, or create a new account there.
3. Deactivate accounts that should no longer be used.

Even before this review is completed, unlinked staff-role accounts are denied login by the authentication provider.

## Optimization fix

The root (`/`) and Application Admin root (`/admin/`) routes were registered using closures. Those registered closures prevent Laravel route caching. They have been replaced with `Route::redirect()` definitions so `route:cache` can serialize the routes.

The optimization workflow itself remains the existing Laravel `optimize` command. No destructive database or migration commands were added.

## Validation performed

- PHP syntax lint passed for all changed PHP files.
- Registered route definitions were scanned; no closure-based route actions remain in `routes/`.
- Automated PHPUnit tests and the frontend production build were not executed in this environment because Composer and the `vendor/` dependencies, and the Node `node_modules/` dependencies, are not installed in this extracted ZIP.

Run locally before deployment:

```bash
composer install
php artisan test
php artisan route:cache
php artisan route:clear
npm ci
npm run build
```

After deployment, test a linked staff login, an unlinked staff login, a Student login, an Applicant login, and the Application Admin optimization operation.
