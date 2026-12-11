import { useEffect, useRef, useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { route } from 'ziggy-js';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import TextInput from '@/Components/TextInput';
import Checkbox from '@/Components/Checkbox';
import CredentialsModal from '@/Components/CredentialsModal';
import ConfirmActionModal from '@/Components/ConfirmActionModal';

const selectClass =
    'mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm';

function Field({ form, name, label, ...props }) {
    return (
        <div>
            <InputLabel htmlFor={name} value={label} />
            <TextInput
                id={name}
                value={form.data[name]}
                onChange={(e) => form.setData(name, e.target.value)}
                className="mt-1 block w-full"
                {...props}
            />
            <InputError message={form.errors[name]} className="mt-1" />
        </div>
    );
}

function CreateForm({ routePrefix, departments, roleOptions, onDone }) {
    const form = useForm({
        ...(roleOptions ? { role: '' } : {}),
        first_name: '',
        middle_name: '',
        last_name: '',
        suffix: '',
        sex: '',
        contact_number: '',
        position: '',
        department_ids: [],
    });

    // Faculty (no role choice) and registrars work within departments.
    const needsDepartments = !roleOptions || form.data.role === 'registrar';
    const departmentError =
        form.errors.department_ids ??
        Object.entries(form.errors).find(([key]) => key.startsWith('department_ids.'))?.[1];

    const toggleDepartment = (id, checked) => {
        form.setData(
            'department_ids',
            checked
                ? [...form.data.department_ids, id]
                : form.data.department_ids.filter((current) => current !== id),
        );
    };

    const handleSubmit = (e) => {
        e.preventDefault();
        form.post(route(`${routePrefix}.store`), { preserveScroll: true, onSuccess: onDone });
    };

    return (
        <form onSubmit={handleSubmit} className="mb-6 space-y-4 rounded-lg bg-white p-6 shadow">
            <p className="text-sm text-gray-600">
                The employee ID and a temporary password are generated for you.
            </p>

            <div className="grid grid-cols-1 gap-4 sm:grid-cols-4">
                <Field form={form} name="first_name" label="First name" required />
                <Field form={form} name="middle_name" label="Middle name" />
                <Field form={form} name="last_name" label="Last name" required />
                <Field form={form} name="suffix" label="Suffix" />
            </div>

            <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div>
                    <InputLabel htmlFor="sex" value="Sex" />
                    <select
                        id="sex"
                        value={form.data.sex}
                        onChange={(e) => form.setData('sex', e.target.value)}
                        className={selectClass}
                        required
                    >
                        <option value="">Select</option>
                        <option value="male">Male</option>
                        <option value="female">Female</option>
                    </select>
                    <InputError message={form.errors.sex} className="mt-1" />
                </div>
                <Field form={form} name="contact_number" label="Contact number" placeholder="09XXXXXXXXX" />
                <Field form={form} name="position" label="Position" />
            </div>

            {roleOptions && (
                <div className="sm:w-1/3">
                    <InputLabel htmlFor="role" value="Role" />
                    <select
                        id="role"
                        value={form.data.role}
                        onChange={(e) => form.setData('role', e.target.value)}
                        className={selectClass}
                        required
                    >
                        <option value="">Select</option>
                        {roleOptions.map((role) => (
                            <option key={role} value={role}>
                                {role[0].toUpperCase() + role.slice(1)}
                            </option>
                        ))}
                    </select>
                    <InputError message={form.errors.role} className="mt-1" />
                </div>
            )}

            {needsDepartments && (
                <fieldset>
                    <legend className="text-sm font-medium text-gray-700">Departments</legend>
                    <div className="mt-2 flex flex-wrap gap-4">
                        {departments.map((department) => (
                            <label key={department.id} className="flex items-center gap-2 text-sm text-gray-700">
                                <Checkbox
                                    checked={form.data.department_ids.includes(department.id)}
                                    onChange={(e) => toggleDepartment(department.id, e.target.checked)}
                                />
                                {department.code} - {department.name}
                            </label>
                        ))}
                    </div>
                    <InputError message={departmentError} className="mt-1" />
                </fieldset>
            )}

            <PrimaryButton disabled={form.processing}>Create account</PrimaryButton>
        </form>
    );
}

/** Account list with create, password reset and activate/deactivate. */
export default function EmployeeAccounts({ title, addLabel, routePrefix, roleOptions = null }) {
    const { employees, pagination, departments, filters } = usePage().props;
    // Temporary passwords arrive through flash so they are never kept in browser history.
    const credentials = usePage().flash?.credentials ?? [];

    const [showForm, setShowForm] = useState(false);
    const [search, setSearch] = useState(filters.search ?? '');
    const [confirmAction, setConfirmAction] = useState(null);

    const searchTimer = useRef(null);
    useEffect(() => () => clearTimeout(searchTimer.current), []);

    const visit = (url, data = {}) =>
        router.get(url, data, { preserveState: true, preserveScroll: true, replace: true });

    const handleSearch = (e) => {
        const value = e.target.value;
        setSearch(value);
        clearTimeout(searchTimer.current);
        searchTimer.current = setTimeout(
            () => visit(route(`${routePrefix}.index`), value ? { search: value } : {}),
            300,
        );
    };

    const handleConfirm = () => {
        const { type, student: employee, status } = confirmAction;
        const options = { preserveScroll: true, onSuccess: () => setConfirmAction(null) };

        if (type === 'reset') {
            router.post(route(`${routePrefix}.reset-password`, employee.id), {}, options);
        } else {
            router.put(route(`${routePrefix}.status`, employee.id), { status }, options);
        }
    };

    return (
        <div className="py-12">
            <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <div className="mb-6 flex items-center justify-between">
                    <h1 className="text-2xl font-semibold text-gray-900">{title}</h1>
                    <PrimaryButton onClick={() => setShowForm(!showForm)}>
                        {showForm ? 'Close' : addLabel}
                    </PrimaryButton>
                </div>

                {showForm && (
                    <CreateForm
                        routePrefix={routePrefix}
                        departments={departments}
                        roleOptions={roleOptions}
                        onDone={() => setShowForm(false)}
                    />
                )}

                <TextInput
                    value={search}
                    onChange={handleSearch}
                    placeholder="Employee ID or name..."
                    aria-label="Search"
                    className="mb-4 w-full sm:w-72"
                />

                <div className="overflow-x-auto rounded-lg bg-white shadow">
                    <table className="min-w-full divide-y divide-gray-200 text-sm">
                        <thead className="bg-gray-50 text-left text-xs uppercase tracking-wider text-gray-500">
                            <tr>
                                <th className="px-4 py-3">Employee ID</th>
                                <th className="px-4 py-3">Name</th>
                                <th className="px-4 py-3">Role</th>
                                <th className="px-4 py-3">Departments</th>
                                <th className="px-4 py-3">Status</th>
                                <th className="px-4 py-3">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-gray-200">
                            {employees.map((employee) => {
                                const active = employee.status === 'active';
                                // The confirm dialog identifies the account by these fields.
                                const target = { ...employee, student_id: employee.employee_id };

                                return (
                                    <tr key={employee.id} className="hover:bg-gray-50">
                                        <td className="px-4 py-3 font-medium text-gray-900">{employee.employee_id}</td>
                                        <td className="px-4 py-3 text-gray-900">
                                            {employee.full_name}
                                            {employee.position && (
                                                <div className="text-xs text-gray-400">{employee.position}</div>
                                            )}
                                        </td>
                                        <td className="px-4 py-3 capitalize text-gray-600">{employee.roles.join(', ')}</td>
                                        <td className="px-4 py-3 text-gray-600">{employee.departments.join(', ') || '—'}</td>
                                        <td className="px-4 py-3">
                                            <span className={`rounded-full px-2.5 py-0.5 text-xs font-medium ${
                                                active ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'
                                            }`}>
                                                {active ? 'Active' : 'Inactive'}
                                            </span>
                                        </td>
                                        <td className="px-4 py-3">
                                            {employee.can_manage ? (
                                                <div className="flex items-center gap-2">
                                                    <SecondaryButton
                                                        onClick={() => setConfirmAction({ type: 'reset', student: target })}
                                                    >
                                                        Reset password
                                                    </SecondaryButton>
                                                    <SecondaryButton
                                                        onClick={() => setConfirmAction({
                                                            type: 'status',
                                                            student: target,
                                                            status: active ? 'inactive' : 'active',
                                                        })}
                                                    >
                                                        {active ? 'Deactivate' : 'Activate'}
                                                    </SecondaryButton>
                                                </div>
                                            ) : (
                                                <span className="text-xs text-gray-400">Not available to you</span>
                                            )}
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>

                    {employees.length === 0 && <p className="py-8 text-center text-gray-500">No accounts found.</p>}

                    {pagination.last_page > 1 && (
                        <nav className="flex items-center justify-between border-t border-gray-200 px-4 py-3">
                            <span className="text-sm text-gray-700">
                                Showing {pagination.from} to {pagination.to} of {pagination.total}
                            </span>
                            <div className="flex space-x-2">
                                {pagination.links.map((link, index) => (
                                    <button
                                        key={index}
                                        type="button"
                                        onClick={() => visit(link.url)}
                                        disabled={link.active || !link.url}
                                        className={`rounded-md border px-3 py-1 text-sm ${
                                            link.active
                                                ? 'border-indigo-600 bg-indigo-600 text-white'
                                                : 'border-gray-300 bg-white text-gray-500 hover:bg-gray-100'
                                        }`}
                                    >
                                        {link.label.replace('&laquo;', '«').replace('&raquo;', '»')}
                                    </button>
                                ))}
                            </div>
                        </nav>
                    )}
                </div>

                <CredentialsModal
                    show={credentials.length > 0}
                    credentials={credentials}
                    onClose={() => router.flash({ credentials: null })}
                />

                <ConfirmActionModal
                    show={!!confirmAction}
                    action={confirmAction?.type}
                    student={confirmAction?.student}
                    status={confirmAction?.status}
                    onClose={() => setConfirmAction(null)}
                    onConfirm={handleConfirm}
                />
            </div>
        </div>
    );
}
