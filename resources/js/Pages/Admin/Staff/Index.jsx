import { Head } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import EmployeeAccounts from '@/Components/EmployeeAccounts';

const ROLES = ['registrar', 'accounting', 'admin'];

export default function StaffIndex() {
    return (
        <AuthenticatedLayout>
            <Head title="Staff Accounts" />
            <EmployeeAccounts
                title="Staff Accounts"
                addLabel="Add staff"
                routePrefix="admin.staff"
                roleOptions={ROLES}
            />
        </AuthenticatedLayout>
    );
}
