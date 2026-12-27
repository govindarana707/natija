<?php

namespace App\Http\Requests;

use App\Models\SchoolClass;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class AcademicStructureIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('access-admin-portal') && Gate::allows('read-academic-records', [SchoolClass::class]);
    }

    public function rules(): array
    {
        return ['search' => ['nullable', 'string', 'max:60'],
            'session_id' => ['nullable', 'integer', 'min:1', 'exists:academic_sessions,id'],
            'offerings_page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
            'cohorts_page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
            'classes_page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
            'sections_page' => ['sometimes', 'integer', 'min:1', 'max:1000000']];
    }
}
