import { Link } from "@inertiajs/react";
import { Lock } from "lucide-react";

export function ReauthBanner({ valid, lifetime }) {
    if (valid) {
        return (
            <div className="flex items-center gap-3 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-xl px-4 py-3 mb-6 text-sm">
                <Lock className="w-4 h-4 flex-shrink-0" />
                <span>
                    Sensitive operations are unlocked (
                    {Math.round(lifetime / 60)} minute window).
                </span>
            </div>
        );
    }
    return (
        <div className="flex flex-col sm:flex-row sm:items-center gap-3 bg-amber-50 border border-amber-200 text-amber-800 rounded-xl px-4 py-3 mb-6 text-sm">
            <Lock className="w-4 h-4 flex-shrink-0" />
            <span className="flex-1">
                Re-authentication required before running any operation that
                modifies data or files.
            </span>
            <Link
                href={route("maintenance.reauth")}
                className="inline-flex items-center justify-center px-3.5 py-1.5 rounded-lg bg-amber-600 text-white text-xs font-semibold hover:bg-amber-700 transition-colors"
            >
                Enter Deployment Password
            </Link>
        </div>
    );
}

export function StatusPill({ ok, children }) {
    return (
        <span
            className={`inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold ${
                ok
                    ? "bg-emerald-100 text-emerald-700"
                    : "bg-red-100 text-red-700"
            }`}
        >
            <span
                className={`w-1.5 h-1.5 rounded-full ${ok ? "bg-emerald-500" : "bg-red-500"}`}
            />
            {children}
        </span>
    );
}
