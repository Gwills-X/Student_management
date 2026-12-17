import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { useForm } from '@inertiajs/react';

export default function ChangePassword() {
    const form = useForm({
        password: '',
        password_confirmation: '',
    });

    function submit(e) {
        e.preventDefault();
        form.put('/password/change');
    }

    return (
        <AuthenticatedLayout title="Change Temporary Password">
            <div className="max-w-md mx-auto mt-10 bg-white border border-gray-200 rounded-2xl p-6">
                <h1 className="text-xl font-bold text-gray-900">Change your temporary password</h1>
                <p className="text-sm text-gray-500 mt-1 mb-5">You must set a new password before continuing.</p>
                <form onSubmit={submit} className="space-y-3">
                    <input type="password" required minLength={8} value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} placeholder="New password" className="w-full px-3 py-2 border border-gray-300 rounded-xl" />
                    <input type="password" required minLength={8} value={form.data.password_confirmation} onChange={(e) => form.setData('password_confirmation', e.target.value)} placeholder="Confirm password" className="w-full px-3 py-2 border border-gray-300 rounded-xl" />
                    {Object.entries(form.errors).map(([key, error]) => <p key={key} className="text-sm text-red-600">{error}</p>)}
                    <button disabled={form.processing} className="w-full px-4 py-2.5 bg-primary-600 text-white rounded-xl font-semibold">
                        {form.processing ? 'Changing...' : 'Change Password'}
                    </button>
                </form>
            </div>
        </AuthenticatedLayout>
    );
}
