<?php

namespace App\Http\Requests\Registrar;

use App\Models\Student;
use Illuminate\Foundation\Http\FormRequest;

/**
 * File-level checks only. Header, encoding, row count and row contents are
 * checked by App\Actions\Registrar\ReadStudentImport.
 */
class ImportUploadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('importStudents', Student::class);
    }

    public function rules(): array
    {
        return [
            // "max" is in kilobytes.
            'file' => ['required', 'file', 'extensions:csv', 'mimes:csv,txt', 'max:2048'],
        ];
    }
}
