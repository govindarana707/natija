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
        return ['session_id' => ['nullable', 'integer', 'min:1', 'exists:academic_sessions,id'], 'search' => ['nullable', 'string', 'max:60'], 'page' => ['sometimes', 'integer', 'min:1', 'max:1000000']];
    }
}
