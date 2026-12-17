import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import Pagination from '@/Components/Pagination';
import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';

export default function Index({
    applications,
    filters = {},
    statuses = [],
    people = [],
    categories = [],
    systemRoles = [],
}) {
    const [search, setSearch] = useState(filters.search || '');
    const [status, setStatus] = useState(filters.status || '');
    const [department, setDepartment] = useState(filters.department || '');
    const [createOpen, setCreateOpen] = useState(false);
    const [personOpen, setPersonOpen] = useState(false);
    const [convertApplication, setConvertApplication] = useState(null);

    const createForm = useForm({
        applicant_user_id: '',
        position_applied_for: '',
        department: '',
        application_date: new Date().toISOString().slice(0, 10),
        status: 'Pending',
        notes: '',
    });

    const personForm = useForm({ name: '', email: '' });

    const convertForm = useForm({
        first_name: '',
        middle_name: '',
        last_name: '',
        date_of_birth: '',
        gender: '',
        phone_number: '',
        email: '',
        residential_address: '',
        employee_category_id: categories[0]?.id || '',
        job_title: '',
        department: '',
        employment_type: 'Full-time',
        date_employed: new Date().toISOString().slice(0, 10),
        employment_status: 'Active',
        system_role: systemRoles[0] || '',
        generate_login: true,
    });

    function applyFilters(e) {
        e?.preventDefault?.();
        router.get('/employment-applications', {
            search: search || undefined,
            status: status || undefined,
            department: department || undefined,
        }, { preserveState: true, replace: true });
    }

    function openConvert(application) {
        const person = application.applicant || {};
        const nameParts = (person.name || '').trim().split(/\s+/);
        convertForm.setData({
            ...convertForm.data,
            first_name: nameParts.shift() || '',
            last_name: nameParts.pop() || '',
            middle_name: nameParts.join(' '),
            phone_number: '',
            email: person.email || '',
            residential_address: '',
            job_title: application.position_applied_for || '',
            department: application.department || '',
        });
        setConvertApplication(application);
    }

    return (
        <AuthenticatedLayout title="Employment Applications">
            <div className="max-w-7xl mx-auto space-y-5">
                <div className="flex items-center justify-between">
                    <div>
                        <h1 className="text-2xl font-bold text-gray-900">Employment Applications</h1>
                        <p className="text-sm text-gray-500">Record applicants and convert approved applications into employees.</p>
                    </div>
                    <div className="flex gap-2">
                        <button onClick={() => setPersonOpen(true)} className="px-4 py-2 border border-gray-300 rounded-xl text-sm">Register Person</button>
                        <button onClick={() => setCreateOpen(true)} className="px-4 py-2 bg-primary-600 text-white rounded-xl text-sm font-semibold">New Application</button>
                    </div>
                </div>

                <div className="bg-white border border-gray-200 rounded-2xl p-4 grid md:grid-cols-4 gap-3">
                    <input value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Search person, number or position" className="px-3 py-2 border border-gray-300 rounded-xl text-sm" />
                    <select value={status} onChange={(e) => setStatus(e.target.value)} className="px-3 py-2 border border-gray-300 rounded-xl text-sm">
                        <option value="">All statuses</option>
                        {statuses.map((item) => <option key={item}>{item}</option>)}
                    </select>
                    <input value={department} onChange={(e) => setDepartment(e.target.value)} placeholder="Department" className="px-3 py-2 border border-gray-300 rounded-xl text-sm" />
                    <button onClick={applyFilters} className="px-4 py-2 bg-primary-600 text-white rounded-xl text-sm">Apply</button>
                </div>

                <div className="bg-white border border-gray-200 rounded-2xl overflow-hidden">
                    <table className="w-full text-sm">
                        <thead className="bg-gray-50 text-gray-500"><tr>
                            <th className="p-3 text-left">Application</th><th className="p-3 text-left">Person</th>
                            <th className="p-3 text-left">Position</th><th className="p-3 text-left">Status</th><th className="p-3 text-right">Actions</th>
                        </tr></thead>
                        <tbody>
                            {applications.data.map((application) => (
                                <tr key={application.id} className="border-t">
                                    <td className="p-3 font-mono text-xs">{application.application_number}</td>
                                    <td className="p-3">{application.applicant?.name || 'Unknown'}<br /><a className="text-primary-600 text-xs" href={`/users/${application.applicant_user_id}`}>View person</a></td>
                                    <td className="p-3">{application.position_applied_for}<div className="text-xs text-gray-500">{application.department || 'No department'}</div></td>
                                    <td className="p-3">{application.status}</td>
                                    <td className="p-3 text-right">
                                        {application.status === 'Approved' && !application.converted_at && (
                                            <button onClick={() => openConvert(application)} className="px-3 py-1.5 bg-emerald-600 text-white rounded-lg text-xs">Convert to Employee</button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    <Pagination links={applications.links} />
                </div>
            </div>

            {createOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4">
                    <div className="absolute inset-0 bg-gray-900/50" onClick={() => setCreateOpen(false)} />
                    <form onSubmit={(e) => { e.preventDefault(); createForm.post('/employment-applications', { onSuccess: () => setCreateOpen(false) }); }} className="relative bg-white rounded-2xl p-6 w-full max-w-lg space-y-3">
                        <h2 className="font-bold">New Employment Application</h2>
                        <select required value={createForm.data.applicant_user_id} onChange={(e) => createForm.setData('applicant_user_id', e.target.value)} className="w-full px-3 py-2 border rounded-xl"><option value="">Select person</option>{people.map((person) => <option key={person.id} value={person.id}>{person.name} (@{person.username})</option>)}</select>
                        <input required value={createForm.data.position_applied_for} onChange={(e) => createForm.setData('position_applied_for', e.target.value)} placeholder="Position applied for" className="w-full px-3 py-2 border rounded-xl" />
                        <input value={createForm.data.department} onChange={(e) => createForm.setData('department', e.target.value)} placeholder="Department" className="w-full px-3 py-2 border rounded-xl" />
                        <input type="date" value={createForm.data.application_date} onChange={(e) => createForm.setData('application_date', e.target.value)} className="w-full px-3 py-2 border rounded-xl" />
                        <select value={createForm.data.status} onChange={(e) => createForm.setData('status', e.target.value)} className="w-full px-3 py-2 border rounded-xl">{statuses.map((item) => <option key={item}>{item}</option>)}</select>
                        <textarea value={createForm.data.notes} onChange={(e) => createForm.setData('notes', e.target.value)} placeholder="Notes" className="w-full px-3 py-2 border rounded-xl" />
                        <div className="flex justify-end gap-2"><button type="button" onClick={() => setCreateOpen(false)} className="px-4 py-2 border rounded-xl">Cancel</button><button className="px-4 py-2 bg-primary-600 text-white rounded-xl">Create</button></div>
                    </form>
                </div>
            )}

            {personOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4">
                    <div className="absolute inset-0 bg-gray-900/50" onClick={() => setPersonOpen(false)} />
                    <form onSubmit={(e) => { e.preventDefault(); personForm.post('/employment-applications/person', { onSuccess: () => setPersonOpen(false) }); }} className="relative bg-white rounded-2xl p-6 w-full max-w-md space-y-3">
                        <h2 className="font-bold">Register Person Without Login</h2>
                        <input required value={personForm.data.name} onChange={(e) => personForm.setData('name', e.target.value)} placeholder="Full name" className="w-full px-3 py-2 border rounded-xl" />
                        <input type="email" value={personForm.data.email} onChange={(e) => personForm.setData('email', e.target.value)} placeholder="Email" className="w-full px-3 py-2 border rounded-xl" />
                        <div className="flex justify-end gap-2"><button type="button" onClick={() => setPersonOpen(false)} className="px-4 py-2 border rounded-xl">Cancel</button><button className="px-4 py-2 bg-primary-600 text-white rounded-xl">Register</button></div>
                    </form>
                </div>
            )}

            {convertApplication && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4">
                    <div className="absolute inset-0 bg-gray-900/50" onClick={() => setConvertApplication(null)} />
                    <form onSubmit={(e) => { e.preventDefault(); convertForm.post(`/employment-applications/${convertApplication.id}/convert`, { onSuccess: () => setConvertApplication(null) }); }} className="relative bg-white rounded-2xl p-6 w-full max-w-2xl max-h-[90vh] overflow-y-auto space-y-3">
                        <h2 className="font-bold">Convert {convertApplication.applicant?.name} to Employee</h2>
                        <p className="text-sm text-gray-500">Applied position: {convertApplication.position_applied_for}</p>
                        <div className="grid md:grid-cols-3 gap-3">
                            <input required value={convertForm.data.first_name} onChange={(e) => convertForm.setData('first_name', e.target.value)} placeholder="First name" className="px-3 py-2 border rounded-xl" />
                            <input value={convertForm.data.middle_name} onChange={(e) => convertForm.setData('middle_name', e.target.value)} placeholder="Middle name" className="px-3 py-2 border rounded-xl" />
                            <input required value={convertForm.data.last_name} onChange={(e) => convertForm.setData('last_name', e.target.value)} placeholder="Last name" className="px-3 py-2 border rounded-xl" />
                            <input required value={convertForm.data.phone_number} onChange={(e) => convertForm.setData('phone_number', e.target.value)} placeholder="Phone number" className="px-3 py-2 border rounded-xl" />
                            <input value={convertForm.data.email} onChange={(e) => convertForm.setData('email', e.target.value)} placeholder="Email" className="px-3 py-2 border rounded-xl" />
                            <input required value={convertForm.data.job_title} onChange={(e) => convertForm.setData('job_title', e.target.value)} placeholder="Actual job title" className="px-3 py-2 border rounded-xl" />
                            <select value={convertForm.data.employee_category_id} onChange={(e) => convertForm.setData('employee_category_id', e.target.value)} className="px-3 py-2 border rounded-xl">{categories.map((category) => <option key={category.id} value={category.id}>{category.name}</option>)}</select>
                            <input value={convertForm.data.department} onChange={(e) => convertForm.setData('department', e.target.value)} placeholder="Department" className="px-3 py-2 border rounded-xl" />
                            <select value={convertForm.data.system_role} onChange={(e) => convertForm.setData('system_role', e.target.value)} className="px-3 py-2 border rounded-xl">{systemRoles.map((role) => <option key={role}>{role}</option>)}</select>
                        </div>
                        <textarea required value={convertForm.data.residential_address} onChange={(e) => convertForm.setData('residential_address', e.target.value)} placeholder="Residential address" className="w-full px-3 py-2 border rounded-xl" />
                        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={convertForm.data.generate_login} onChange={(e) => convertForm.setData('generate_login', e.target.checked)} /> Generate or activate login account</label>
                        <div className="flex justify-end gap-2"><button type="button" onClick={() => setConvertApplication(null)} className="px-4 py-2 border rounded-xl">Cancel</button><button className="px-4 py-2 bg-emerald-600 text-white rounded-xl">Convert</button></div>
                    </form>
                </div>
            )}
        </AuthenticatedLayout>
    );
}
