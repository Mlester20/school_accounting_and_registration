<?php

namespace App\Support;

use App\Enums\Sex;
use Illuminate\Validation\Rule;

class EmployeeRules
{
    /** @return array<string, array<int, mixed>> Personal details shared by faculty and staff forms. */
    public static function profile(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'suffix' => ['nullable', 'string', 'max:10'],
            'sex' => ['required', Rule::in(Sex::cases())],
            'contact_number' => ['nullable', 'string', 'regex:/^(09|\+639)\d{9}$/'],
            'position' => ['nullable', 'string', 'max:100'],
        ];
    }
}
