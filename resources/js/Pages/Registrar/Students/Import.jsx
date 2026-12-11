import { useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { route } from 'ziggy-js';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';

function UploadForm() {
    const { data, setData, post, processing, errors } = useForm({ file: null });

    const handleSubmit = (e) => {
        e.preventDefault();
        post(route('registrar.students.import.upload'));
    };

    return (
        <form onSubmit={handleSubmit} className="bg-white p-6 rounded-lg shadow space-y-6">
            <p className="text-sm text-gray-600">
                You will see a preview first. No students are added until you confirm.
            </p>

            <div>
                <InputLabel htmlFor="file" value="CSV file" />
                <input
                    id="file"
                    type="file"
                    accept=".csv"
                    onChange={(e) => setData('file', e.target.files[0] ?? null)}
                    className="mt-1 block w-full text-sm text-gray-700"
                />
                <InputError message={errors.file} className="mt-2" />
            </div>

            <div className="rounded-md bg-blue-50 p-4 text-sm text-blue-800">
                <ul className="list-disc pl-5">
                    <li>CSV (UTF-8), up to 2 MB and 2000 students</li>
                    <li>
                        Header row with these columns, in any order: student_id, first_name, middle_name,
                        last_name, suffix, sex, contact_number, program_code, year_level
                    </li>
                </ul>
            </div>

            <div className="flex items-center gap-4">
                <PrimaryButton disabled={!data.file || processing}>Upload &amp; Preview</PrimaryButton>
                <a
                    href={route('registrar.students.import.template')}
                    className="text-sm text-indigo-600 hover:text-indigo-900"
                >
                    Download template
                </a>
                <Link
                    href={route('registrar.students.index')}
                    className="text-sm text-gray-600 hover:text-gray-900"
                >
                    Cancel
                </Link>
            </div>
        </form>
    );
}

function Preview({ preview }) {
    const [processing, setProcessing] = useState(false);
    const options = {
        onStart: () => setProcessing(true),
        onFinish: () => setProcessing(false),
    };

    const handleConfirm = () => {
        router.post(route('registrar.students.import.commit', preview.token), {}, options);
    };

    const handleCancel = () => {
        router.delete(route('registrar.students.import.destroy', preview.token), options);
    };

    const stats = [
        { label: 'Total rows', value: preview.total, className: 'bg-gray-50 text-gray-900' },
        { label: 'Valid', value: preview.valid, className: 'bg-green-50 text-green-700' },
        { label: 'Invalid (will be skipped)', value: preview.invalid, className: 'bg-red-50 text-red-700' },
    ];

    return (
        <div className="space-y-6">
            <div className="bg-white p-6 rounded-lg shadow">
                <h2 className="text-lg font-medium text-gray-900">Preview: {preview.filename}</h2>
                <dl className="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-3">
                    {stats.map((stat) => (
                        <div key={stat.label} className={`rounded-lg p-4 text-center ${stat.className}`}>
                            <dt className="text-sm font-medium">{stat.label}</dt>
                            <dd className="mt-2 text-3xl font-bold">{stat.value}</dd>
                        </div>
                    ))}
                </dl>
            </div>

            {preview.rowErrors.length > 0 && (
                <div className="bg-white p-6 rounded-lg shadow overflow-x-auto">
                    <h2 className="mb-4 text-lg font-medium text-gray-900">Rows with errors</h2>
                    <table className="min-w-full divide-y divide-gray-200 text-sm">
                        <thead>
                            <tr className="text-left text-gray-500">
                                <th className="px-4 py-2">Row</th>
                                <th className="px-4 py-2">Error</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-gray-200">
                            {preview.rowErrors.map((error) => (
                                <tr key={error.row}>
                                    <td className="px-4 py-2 whitespace-nowrap">{error.row}</td>
                                    <td className="px-4 py-2 text-red-600">{error.reason}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {preview.invalid > preview.rowErrors.length && (
                        <p className="mt-2 text-sm text-gray-500">
                            Showing the first {preview.rowErrors.length} of {preview.invalid} rows with errors.
                        </p>
                    )}
                </div>
            )}

            <div className="flex items-center gap-4">
                <PrimaryButton onClick={handleConfirm} disabled={processing || preview.valid === 0}>
                    Import {preview.valid} student{preview.valid === 1 ? '' : 's'}
                </PrimaryButton>
                <SecondaryButton onClick={handleCancel} disabled={processing}>
                    Cancel import
                </SecondaryButton>
            </div>
        </div>
    );
}

export default function ImportStudents({ preview }) {
    return (
        <AuthenticatedLayout>
            <Head title="Import Students" />
            <div className="py-12">
                <div className="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
                    <h1 className="mb-6 text-2xl font-semibold text-gray-900">Import Students from CSV</h1>
                    {preview ? <Preview preview={preview} /> : <UploadForm />}
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
