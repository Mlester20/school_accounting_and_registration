<?php

namespace App\Actions\Registrar;

use App\Models\Program;
use App\Models\User;
use App\Support\StudentRules;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Parses and validates a student CSV without writing anything.
 * Preview and commit both use this, so they always agree.
 *
 * Problems with the file as a whole throw a ValidationException on "file".
 * Problems with single rows are returned in "errors".
 */
class ReadStudentImport
{
    public const COLUMNS = [
        'student_id', 'first_name', 'middle_name', 'last_name', 'suffix',
        'sex', 'contact_number', 'program_code', 'year_level',
    ];

    public const MAX_ROWS = 2000;

    private const MESSAGES = [
        'student_id.regex' => 'student_id must be in the format YYYY-NNNNN',
        'student_id.unique' => 'student_id already exists',
        'sex.in' => 'sex must be male, female, m, or f',
        'contact_number.regex' => 'contact_number must be a Philippine mobile number (09XXXXXXXXX or +639XXXXXXXXX)',
    ];

    /**
     * @return array{total: int, valid: list<array<string, mixed>>, errors: list<array{row: int, reason: string}>}
     */
    public function handle(User $actor, string $contents): array
    {
        $records = $this->parse($contents);
        $departmentIds = $actor->departmentIds();

        $programIds = Program::whereIn('department_id', $departmentIds)
            ->pluck('id', 'code')
            ->mapWithKeys(fn ($id, $code) => [strtoupper($code) => $id]);

        $rules = StudentRules::create($departmentIds);
        $valid = [];
        $errors = [];
        $seen = [];

        foreach ($records as $rowNumber => $record) {
            if ($record === null) {
                $errors[] = ['row' => $rowNumber, 'reason' => 'wrong number of columns'];

                continue;
            }

            $data = array_map(fn ($value) => $value === '' ? null : $value, $record);

            $sex = strtolower($data['sex'] ?? '');
            $data['sex'] = ['m' => 'male', 'f' => 'female'][$sex] ?? ($sex ?: null);

            $programCode = strtoupper($data['program_code'] ?? '');
            $data['program_id'] = $programIds[$programCode] ?? null;

            $validator = Validator::make(
                $data,
                $data['program_id'] ? $rules : Arr::except($rules, 'program_id'),
                self::MESSAGES,
            );
            $reasons = $validator->errors()->all();

            // The same message for a missing program and another department's program.
            if (! $data['program_id']) {
                $reasons[] = $programCode === '' ? 'program_code is required' : 'unknown program';
            }

            $studentId = $data['student_id'];
            if ($studentId !== null) {
                if (isset($seen[$studentId])) {
                    $reasons[] = "student_id is repeated in the file (first seen on row {$seen[$studentId]})";
                } else {
                    $seen[$studentId] = $rowNumber;
                }
            }

            if ($reasons !== []) {
                $errors[] = ['row' => $rowNumber, 'reason' => implode('; ', $reasons)];

                continue;
            }

            $valid[] = Arr::except($data, 'program_code');
        }

        return ['total' => count($records), 'valid' => $valid, 'errors' => $errors];
    }

    /**
     * Keyed by spreadsheet row number (the header is row 1). Null marks a malformed row.
     *
     * @return array<int, array<string, string>|null>
     */
    private function parse(string $contents): array
    {
        if (! mb_check_encoding($contents, 'UTF-8')) {
            $this->reject('The file is not UTF-8. In Excel, save it as "CSV UTF-8".');
        }

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, preg_replace('/^\xEF\xBB\xBF/', '', $contents));
        rewind($stream);

        $read = fn () => fgetcsv($stream, null, ',', '"', '');

        $header = array_map(fn ($cell) => trim((string) $cell), $read() ?: []);
        if (count($header) !== count(self::COLUMNS) || array_diff(self::COLUMNS, $header) !== []) {
            $this->reject('Invalid header. Expected: '.implode(', ', self::COLUMNS));
        }

        $records = [];
        for ($rowNumber = 2; ($cells = $read()) !== false; $rowNumber++) {
            $cells = array_map(fn ($cell) => trim((string) $cell), $cells);

            // Blank lines still count towards row numbers.
            if (implode('', $cells) === '') {
                continue;
            }

            $records[$rowNumber] = count($cells) === count($header) ? array_combine($header, $cells) : null;

            if (count($records) > self::MAX_ROWS) {
                $this->reject('The file has more than '.self::MAX_ROWS.' data rows.');
            }
        }

        fclose($stream);

        if ($records === []) {
            $this->reject('The file has no data rows.');
        }

        return $records;
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
