<?php

namespace App\Http\Controllers\Registrar;

use App\Actions\Registrar\CommitStudentImport;
use App\Actions\Registrar\PreviewStudentImport;
use App\Actions\Registrar\ReadStudentImport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Registrar\ImportUploadRequest;
use App\Models\Program;
use App\Models\Student;
use App\Models\TempImport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImportController extends Controller
{
    private const UNUSABLE = 'That import has expired or was already processed. Please upload the file again.';

    public function index(): Response
    {
        Gate::authorize('importStudents', Student::class);

        return Inertia::render('Registrar/Students/Import', ['preview' => null]);
    }

    public function upload(ImportUploadRequest $request, PreviewStudentImport $preview): RedirectResponse
    {
        $token = $preview->handle($request->user(), $request->file('file'));

        return redirect()->route('registrar.students.import.show', $token);
    }

    public function show(Request $request, ReadStudentImport $reader, string $token): Response|RedirectResponse
    {
        Gate::authorize('importStudents', Student::class);

        $import = TempImport::usableBy($request->user(), $token)->first();
        $contents = $import ? Storage::disk('private')->get($import->path()) : null;

        if ($contents === null) {
            return $this->unusable();
        }

        $read = $reader->handle($request->user(), $contents);

        return Inertia::render('Registrar/Students/Import', [
            'preview' => [
                'token' => $import->token,
                'filename' => $import->filename,
                'total' => $read['total'],
                'valid' => count($read['valid']),
                'invalid' => count($read['errors']),
                'rowErrors' => array_slice($read['errors'], 0, 50),
            ],
        ]);
    }

    public function commit(Request $request, CommitStudentImport $commit, string $token): RedirectResponse
    {
        $result = $commit->handle($request->user(), $token);

        if ($result === null) {
            return $this->unusable();
        }

        return redirect()->route('registrar.students.index')->with('import_result', $result);
    }

    /** Cancels a pending import without importing anything. */
    public function destroy(Request $request, string $token): RedirectResponse
    {
        Gate::authorize('importStudents', Student::class);

        TempImport::usableBy($request->user(), $token)->first()?->discard();

        return redirect()->route('registrar.students.index');
    }

    public function template(Request $request): StreamedResponse
    {
        Gate::authorize('importStudents', Student::class);

        $programCode = Program::whereIn('department_id', $request->user()->departmentIds())
            ->orderBy('code')
            ->value('code') ?? 'BSIT';

        $rows = [
            ReadStudentImport::COLUMNS,
            ['2025-00001', 'Juan', 'Dela', 'Cruz', '', 'male', '09171234567', $programCode, 1],
            ['2025-00002', 'Maria', 'Santos', 'Reyes', 'Jr', 'female', '09189876543', $programCode, 2],
        ];

        return response()->streamDownload(function () use ($rows) {
            $output = fopen('php://output', 'w');
            foreach ($rows as $row) {
                fputcsv($output, $row, ',', '"', '');
            }
            fclose($output);
        }, 'student_import_template.csv', ['Content-Type' => 'text/csv']);
    }

    private function unusable(): RedirectResponse
    {
        return redirect()->route('registrar.students.index')->with('import_error', self::UNUSABLE);
    }
}
