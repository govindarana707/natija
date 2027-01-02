<?php

namespace App\Http\Requests;

use App\Models\TeacherAssignment;
use App\Support\SectionLabel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class CreateTeacherAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', TeacherAssignment::class);
    }

    protected function prepareForValidation(): void
    {
        if ($this->exists('section_label')) {
            $this->merge(['section_label' => SectionLabel::normalize($this->input('section_label'))]);
        }
        if (is_string($this->input('reason'))) {
            $this->merge(['reason' => \Normalizer::normalize(trim($this->input('reason')), \Normalizer::FORM_C)]);
        }
    }

    public function rules(): array
    {
        $rules = [];
        foreach (['teacher_user_id', 'class_id', 'subject_id'] as $field) {
            $rules[$field] = ['required', 'integer', 'min:1'];
        }

        return $rules + ['timezone' => ['sometimes', 'string', 'in:Asia/Kathmandu'],
            'section_label' => ['present', 'string', 'max:40'],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i:s'],
            'ends_at' => ['nullable', 'date_format:Y-m-d\TH:i:s', 'after:starts_at'],
            'reason' => ['required', 'string', 'max:500', 'not_regex:/[\x00-\x1F\x7F]/u'],
            'confirmed' => ['required', 'accepted'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (array_diff(array_keys($this->all()), ['_token', ...array_keys($this->rules())]) !== []) {
                $validator->errors()->add('assignment', 'Only approved assignment fields may be supplied.');
            }
        });
    }
}
