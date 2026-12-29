<?php

namespace App\Http\Requests;

use App\Support\SectionLabel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class TeacherAcademicScopeRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->exists('section_label')) {
            $this->merge(['section_label' => SectionLabel::normalize($this->input('section_label'))]);
        }
    }

    public function authorize(): bool
    {
        return Gate::allows('access-teacher-portal');
    }

    public function rules(): array
    {
        return ['session_id' => ['required', 'integer', 'min:1'], 'class_id' => ['required', 'integer', 'min:1'], 'subject_id' => ['required', 'integer', 'min:1'], 'section_label' => ['present', 'string', 'max:40']];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function ($v) {
            if (array_diff(array_keys($this->all()), array_keys($this->rules()))) {
                $v->errors()->add('scope', 'Supply only the exact assignment scope.');
            }
        });
    }
}
