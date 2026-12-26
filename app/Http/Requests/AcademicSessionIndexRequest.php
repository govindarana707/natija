<?php

namespace App\Http\Requests;

use App\Models\AcademicSession;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AcademicSessionIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('access-admin-portal') && Gate::allows('read-academic-records', [AcademicSession::class]);
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:30'],
            'status' => ['nullable', Rule::in(['Planned', 'Active', 'Completed', 'Archived'])],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
        ];
    }
}
