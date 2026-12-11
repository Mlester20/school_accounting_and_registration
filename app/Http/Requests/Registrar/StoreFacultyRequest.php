<?php

namespace App\Http\Requests\Registrar;

use App\Enums\UserRole;
use App\Models\User;
use App\Support\EmployeeRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFacultyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('assignRole', [User::class, UserRole::Faculty]);
    }

    public function rules(): array
    {
        return EmployeeRules::profile() + [
            'department_ids' => ['required', 'array', 'min:1'],
            'department_ids.*' => ['integer', 'distinct', Rule::in($this->user()->departmentIds())],
        ];
    }

    public function messages(): array
    {
        return [
            'department_ids.required' => 'Choose at least one department.',
            'department_ids.*.in' => 'You can only choose your own departments.',
        ];
    }
}
