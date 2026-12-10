import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";

export default function ApplicationAdminLayout({ title, children }) {
    return (
        <AuthenticatedLayout title={title} panel="admin">
            {children}
        </AuthenticatedLayout>
    );
}
