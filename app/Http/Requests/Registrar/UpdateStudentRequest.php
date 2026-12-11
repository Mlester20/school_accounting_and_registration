<?php

namespace App\Http\Requests\Registrar;

use App\Support\StudentRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;

class UpdateStudentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('students.manage');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = StudentRules::create($this->user()->departmentIds());

        // The student ID cannot be changed after creation.
        return Arr::except($rules, 'student_id');
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $this->request->remove('user_fk_id');
        $this->request->remove('status');
        $this->request->remove('user_id');
        $this->request->remove('student_id');
    }
}