<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Models\User;
use App\Support\EmployeeRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStaffRequest extends FormRequest
{
    /** Faculty accounts are created by registrars, students from the master list. */
    public const ROLES = [UserRole::Registrar, UserRole::Accounting, UserRole::Admin];

    public function authorize(): bool
    {
        return $this->user()->can('assignRole', [User::class, UserRole::Registrar]);
    }

    public function rules(): array
    {
        return EmployeeRules::profile() + [
            'role' => ['required', Rule::enum(UserRole::class)->only(self::ROLES)],
            // Only registrars are limited to departments.
            'department_ids' => ['exclude_unless:role,registrar', 'required', 'array', 'min:1'],
            'department_ids.*' => ['exclude_unless:role,registrar', 'integer', 'distinct', 'exists:departments,id'],
        ];
    }

    public function messages(): array
    {
        return ['department_ids.required' => 'Choose at least one department for a registrar.'];
    }
}
