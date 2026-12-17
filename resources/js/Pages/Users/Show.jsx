import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Link } from '@inertiajs/react';

export default function Show({ person }) {
    const employee = person.employee;
    const student = person.student;

    return (
        <AuthenticatedLayout title={`${person.name} - Person Profile`}>
            <div className="max-w-6xl mx-auto space-y-5">
                <div className="bg-white border border-gray-200 rounded-2xl p-6">
                    <h1 className="text-2xl font-bold text-gray-900">{person.name}</h1>
                    <p className="text-sm text-gray-500">@{person.username}</p>
                    <p className="text-sm text-gray-600">{person.email || 'No email'}</p>
                </div>

                <div className="grid lg:grid-cols-2 gap-5">
                    <section className="bg-white border border-gray-200 rounded-2xl p-5">
                        <h2 className="font-bold mb-3">Account Information</h2>
                        <p className="text-sm">Status: <b>{person.is_active ? 'Active' : 'Inactive'}</b></p>
                        <p className="text-sm">Credentials: <b>{person.has_login_credentials === false ? 'Not available' : 'Available'}</b></p>
                        <p className="text-sm">Role: <b>{person.roles?.map((role) => role.name).join(', ') || 'None'}</b></p>
                        <p className="text-sm">Must change password: <b>{person.must_change_password ? 'Yes' : 'No'}</b></p>
                    </section>

                    <section className="bg-white border border-gray-200 rounded-2xl p-5">
                        <h2 className="font-bold mb-3">Employment Information</h2>
                        {employee ? (
                            <div className="text-sm space-y-1">
                                <p><b>{employee.employee_number}</b></p>
                                <p>{employee.job_title} — {employee.department || 'No department'}</p>
                                <p>Status: {employee.employment_status}</p>
                                <Link href={`/employees/${employee.id}`} className="text-primary-700 font-semibold">View employee profile</Link>
                            </div>
                        ) : <p className="text-sm text-gray-500">No employee record.</p>}
                        <div className="mt-3 space-y-2">
                            {(person.employment_applications || []).map((application) => (
                                <div key={application.id} className="border border-gray-100 rounded-xl p-3 text-sm">
                                    <p className="font-semibold">{application.application_number} — {application.position_applied_for}</p>
                                    <p className="text-gray-500">{application.status}</p>
                                </div>
                            ))}
                        </div>
                    </section>

                    <section className="bg-white border border-gray-200 rounded-2xl p-5">
                        <h2 className="font-bold mb-3">Admission Information</h2>
                        {(person.admission_applications || []).map((application) => (
                            <div key={application.id} className="border border-gray-100 rounded-xl p-3 text-sm mb-2">
                                <Link href={`/admissions/applications/${application.id}`} className="font-semibold text-primary-700">{application.application_number}</Link>
                                <p>{application.status}</p>
                            </div>
                        ))}
                        {(person.admission_applications || []).length === 0 && <p className="text-sm text-gray-500">No admission applications.</p>}
                    </section>

                    <section className="bg-white border border-gray-200 rounded-2xl p-5">
                        <h2 className="font-bold mb-3">Student Information</h2>
                        {student ? (
                            <div className="text-sm space-y-1">
                                <p><b>{student.admission_number}</b></p>
                                <p>Status: {student.status}</p>
                                <Link href={`/students/${student.id}`} className="text-primary-700 font-semibold">View student record</Link>
                            </div>
                        ) : <p className="text-sm text-gray-500">No student record.</p>}
                    </section>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
