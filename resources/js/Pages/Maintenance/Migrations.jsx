import MaintenanceLayout from "@/Components/MaintenanceLayout";
import { ReauthBanner } from "@/Components/MaintenanceNav";
import ConfirmationModal from "@/Components/ConfirmationModal";
import { Head, router } from "@inertiajs/react";
import { useState } from "react";
import {
    AlertTriangle,
    CheckCircle2,
    Clock,
    PlayCircle,
    RefreshCw,
    ShieldAlert,
    XCircle,
} from "lucide-react";

function displayCount(value) {
    return Number.isInteger(value) ? value : "—";
}

function statusLabel(status) {
    return {
        executed: "Executed",
        pending: "Pending",
        missing_file: "Missing File",
        error: "Error",
    }[status] ?? "Error";
}

function StatusIcon({ status }) {
    if (status === "executed") {
        return <CheckCircle2 className="w-4 h-4 text-emerald-500 flex-shrink-0" />;
    }

    if (status === "pending") {
        return <Clock className="w-4 h-4 text-amber-500 flex-shrink-0" />;
    }

    if (status === "missing_file") {
        return <ShieldAlert className="w-4 h-4 text-red-500 flex-shrink-0" />;
    }

    return <XCircle className="w-4 h-4 text-red-500 flex-shrink-0" />;
}

export default function MaintenanceMigrations({ status, reauth_valid }) {
    const [confirming, setConfirming] = useState(false);
    const [processing, setProcessing] = useState(false);

    function run() {
        setProcessing(true);
        router.post(
            route("maintenance.migrations.run"),
            {},
            {
                onFinish: () => {
                    setProcessing(false);
                    setConfirming(false);
                },
            },
        );
    }

    function refresh() {
        router.reload({ only: ["status"], preserveScroll: true });
    }

    const trackingTableLabel =
        status.tracking_table_exists === true
            ? "Exists"
            : status.tracking_table_exists === false
              ? "Missing"
              : "Unknown";
    const cards = [
        ["Total Migration Files", status.migration_files_count],
        ["Executed Migrations", status.executed_count],
        ["Pending Migrations", status.pending_count],
        ["Missing Migration Files", status.missing_file_count],
        ["Migration Tracking Table", trackingTableLabel],
    ];
    const canRun =
        status.available &&
        status.can_run &&
        status.pending_count > 0 &&
        reauth_valid &&
        !processing;

    return (
        <MaintenanceLayout
            title="Migrations"
            heading="Database Migrations"
            description="Review deployed migration files and database history. Migrations run only after an administrator confirms the action."
        >
            <Head title="Migrations — Maintenance" />
            <ReauthBanner valid={reauth_valid} lifetime={900} />

            <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-5 gap-4 mb-6">
                {cards.map(([label, value]) => (
                    <div
                        key={label}
                        className="bg-white border border-gray-200 rounded-2xl p-4 shadow-sm min-w-0"
                    >
                        <p className="text-xs font-semibold text-gray-500 uppercase tracking-wide">
                            {label}
                        </p>
                        <p className="mt-2 text-2xl font-bold text-gray-900 break-words">
                            {typeof value === "string"
                                ? value
                                : displayCount(value)}
                        </p>
                    </div>
                ))}
            </div>

            {!status.available && (
                <div className="bg-red-50 border border-red-200 rounded-2xl px-4 py-3 mb-5 text-sm text-red-800 flex items-start gap-3">
                    <AlertTriangle className="w-4 h-4 mt-0.5 flex-shrink-0" />
                    <div>
                        <p className="font-semibold">
                            {status.database_connected
                                ? "Migration status could not be read."
                                : "Database connection failed."}
                        </p>
                        <p className="mt-1 break-words">
                            {status.database_error ??
                                status.error ??
                                "The database migration status is unavailable."}
                        </p>
                    </div>
                </div>
            )}

            {status.warning && (
                <div className="bg-amber-50 border border-amber-200 rounded-2xl px-4 py-3 mb-5 text-sm text-amber-800 flex items-start gap-3">
                    <AlertTriangle className="w-4 h-4 mt-0.5 flex-shrink-0" />
                    <p>{status.warning}</p>
                </div>
            )}

            {status.available &&
                status.tracking_table_exists === false &&
                status.database_ready && (
                    <div className="bg-amber-50 border border-amber-200 rounded-2xl px-4 py-3 mb-5 text-sm text-amber-800 flex items-start gap-3">
                        <AlertTriangle className="w-4 h-4 mt-0.5 flex-shrink-0" />
                        <p>
                            The migration tracking table is not initialized. The
                            database has no existing tables, so an initial
                            migration run can safely create the schema and
                            tracking table.
                        </p>
                    </div>
                )}

            <div className="bg-white border border-gray-200 rounded-2xl p-5 shadow-sm mb-6">
                <div className="flex flex-col sm:flex-row sm:items-center gap-4">
                    <div className="flex-1">
                        <h2 className="font-semibold text-gray-900">
                            Run pending migrations
                        </h2>
                        <p className="text-sm text-gray-500 mt-1">
                            {status.available &&
                            status.migration_files_count === 0
                                ? "No migration files are available."
                                : status.available &&
                                    status.pending_count === 0
                                  ? "Your database is up to date. There are no pending migrations."
                                  : status.available
                                    ? `${status.pending_count} pending migration(s). Only pending migration files will run.`
                                    : "Migration counts are unavailable until the database status can be read."}
                        </p>
                    </div>
                    <div className="flex flex-col sm:flex-row gap-2">
                        <button
                            type="button"
                            onClick={refresh}
                            disabled={processing}
                            className="inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl border border-gray-300 text-gray-700 text-sm font-semibold hover:bg-gray-50 disabled:opacity-50 transition-colors"
                        >
                            <RefreshCw className="w-4 h-4" />
                            Refresh Status
                        </button>
                        <button
                            type="button"
                            disabled={!canRun}
                            onClick={() => setConfirming(true)}
                            className="inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-primary-600 text-white text-sm font-semibold hover:bg-primary-700 disabled:opacity-40 disabled:cursor-not-allowed transition-colors"
                        >
                            <PlayCircle className="w-4 h-4" />
                            {processing ? "Running..." : "Run Pending Migrations"}
                        </button>
                    </div>
                </div>
            </div>

            <div className="bg-white border border-gray-200 rounded-2xl shadow-sm overflow-hidden">
                <div className="px-5 py-4 border-b border-gray-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-1">
                    <h2 className="font-semibold text-gray-900">
                        Migration history
                    </h2>
                    <span className="text-xs text-gray-500">
                        {status.available
                            ? `${status.executed_count} recorded · ${status.pending_count} pending · ${status.missing_file_count} missing file(s)`
                            : "Database history unavailable"}
                    </span>
                </div>
                {status.migrations.length === 0 ? (
                    <p className="px-5 py-8 text-center text-sm text-gray-500">
                        {status.available
                            ? "No migration files or migration records were found."
                            : "Migration records cannot be displayed until the database status is available."}
                    </p>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[720px] text-left">
                            <thead className="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                                <tr>
                                    <th className="px-5 py-3 font-semibold">
                                        Migration Name
                                    </th>
                                    <th className="px-5 py-3 font-semibold">
                                        Status
                                    </th>
                                    <th className="px-5 py-3 font-semibold">
                                        Batch
                                    </th>
                                    <th className="px-5 py-3 font-semibold">
                                        Execution Information
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-100">
                                {status.migrations.map((migration) => (
                                    <tr key={migration.name}>
                                        <td className="px-5 py-3 font-mono text-xs text-gray-700">
                                            {migration.name}
                                        </td>
                                        <td className="px-5 py-3">
                                            <span
                                                className={`inline-flex items-center gap-1.5 text-xs font-semibold ${
                                                    migration.status ===
                                                    "executed"
                                                        ? "text-emerald-700"
                                                        : migration.status ===
                                                            "pending"
                                                          ? "text-amber-700"
                                                          : "text-red-700"
                                                }`}
                                            >
                                                <StatusIcon
                                                    status={migration.status}
                                                />
                                                {statusLabel(migration.status)}
                                            </span>
                                        </td>
                                        <td className="px-5 py-3 text-sm text-gray-600">
                                            {migration.batch ?? "—"}
                                        </td>
                                        <td className="px-5 py-3 text-sm text-gray-600">
                                            {migration.execution_info ?? "—"}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>

            <ConfirmationModal
                isOpen={confirming}
                isDanger
                processing={processing}
                title="Run database migrations?"
                confirmText="Yes, run migrations"
                onClose={() => !processing && setConfirming(false)}
                onConfirm={run}
                message={
                    status.tracking_table_exists === false
                        ? "This initial run will create the migration tracking table and execute every available migration against an empty database. Back up or verify the target database before continuing."
                        : `This will execute ${status.pending_count} pending migration(s) against the production database. Back up your database before continuing.`
                }
            />
        </MaintenanceLayout>
    );
}
