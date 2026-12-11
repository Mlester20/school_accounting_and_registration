<?php

namespace App\Actions\Registrar;

use App\Models\Student;
use App\Models\TempImport;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

/**
 * Imports the valid rows of a previewed file. The stored file is validated
 * again here because the database may have changed since the preview.
 */
class CommitStudentImport
{
    public function __construct(private ReadStudentImport $reader) {}

    /**
     * Returns null when the token cannot be used.
     *
     * @return array{imported: int, skipped: int, errors: list<array{row: int, reason: string}>}|null
     */
    public function handle(User $actor, string $token): ?array
    {
        Gate::forUser($actor)->authorize('importStudents', Student::class);

        $result = DB::transaction(function () use ($actor, $token) {
            // The row lock makes a second, simultaneous submit wait and then find nothing.
            $import = TempImport::usableBy($actor, $token)->lockForUpdate()->first();
            $contents = $import ? Storage::disk('private')->get($import->path()) : null;

            if ($contents === null) {
                return null;
            }

            $read = $this->reader->handle($actor, $contents);

            foreach ($read['valid'] as $attributes) {
                Student::create($attributes);
            }

            $result = [
                'imported' => count($read['valid']),
                'skipped' => count($read['errors']),
                'errors' => array_slice($read['errors'], 0, 50),
            ];

            // Counts only: no names, IDs or file names in the audit log.
            activity()
                ->causedBy($actor)
                ->withProperties([
                    'type' => 'student_import',
                    'imported' => $result['imported'],
                    'skipped' => $result['skipped'],
                ])
                ->log('student import');

            $import->delete();

            return $result;
        });

        // The file is removed only after the database changes are committed.
        if ($result !== null) {
            Storage::disk('private')->delete(TempImport::pathFor($token));
        }

        return $result;
    }
}
