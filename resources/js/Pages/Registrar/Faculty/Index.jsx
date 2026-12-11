import { Head } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import EmployeeAccounts from '@/Components/EmployeeAccounts';

export default function FacultyIndex() {
    return (
        <AuthenticatedLayout>
            <Head title="Faculty Accounts" />
            <EmployeeAccounts title="Faculty Accounts" addLabel="Add faculty" routePrefix="registrar.faculty" />
        </AuthenticatedLayout>
    );
}
