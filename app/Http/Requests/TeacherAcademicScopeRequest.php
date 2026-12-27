<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class TeacherAcademicScopeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('access-teacher-portal');
    }

    public function rules(): array
    {
        return ['session_id' => ['required', 'integer', 'min:1'], 'class_offering_id' => ['required', 'integer', 'min:1'],
            'cohort_id' => ['required', 'integer', 'min:1'], 'subject_offering_id' => ['required', 'integer', 'min:1'],
            'section_id' => ['present', 'nullable', 'integer', 'min:1']];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (array_diff(array_keys($this->all()), array_keys($this->rules())) !== []) {
                $validator->errors()->add('scope', 'Supply only the exact assignment scope.');
            }
        });
    }
}
