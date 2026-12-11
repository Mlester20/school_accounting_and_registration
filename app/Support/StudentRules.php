<?php

namespace App\Support;

use App\Enums\Sex;
use Illuminate\Validation\Rule;

/**
 * Single source of truth for student record validation, shared by the manual
 * create/edit forms and the CSV import.
 */
class StudentRules
{
    /**
     * @param  array<int, int>  $departmentIds  Departments the actor may add students to.
     * @return array<string, array<int, mixed>>
     */
    public static function create(array $departmentIds): array
    {
        return [
            // Soft-deleted students still hold their ID (unique index), so they count as taken.
            'student_id' => [
                'required',
                'string',
                'regex:/^\d{4}-\d{5}$/',
                Rule::unique('students', 'student_id'),
                Rule::unique('users', 'user_id'),
            ],
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'suffix' => ['nullable', 'string', 'max:10'],
            'sex' => ['required', Rule::in(Sex::cases())],
            'contact_number' => ['nullable', 'string', 'regex:/^(09|\+639)\d{9}$/'],
            'year_level' => ['required', 'integer', 'between:1,6'],
            'program_id' => ['required', 'integer', Rule::exists('programs', 'id')->whereIn('department_id', $departmentIds)],
        ];
    }
}
