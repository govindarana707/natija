<?php

namespace App\Http\Requests;

use App\Authorization\StaffPermissions;
use App\Support\SectionLabel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveMarksRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() && StaffPermissions::ready($this->user());
    }

    protected function prepareForValidation(): void
    {
        if ($this->exists('section_label')) {
            $this->merge(['section_label' => SectionLabel::normalize($this->input('section_label'))]);
        }
    }

    public function rules(): array
    {
        $rules = [];
        foreach (['exam_id', 'class_id', 'exam_subject_id', 'expected_exam_revision', 'configuration_revision', 'roster_revision'] as $key) {
            $rules[$key] = ['required', 'integer', 'min:1'];
        }

        return $rules + ['section_label' => ['present', 'string', 'max:40'], 'action' => ['required', Rule::in(['save', 'submit', 'verify', 'return'])], 'reason' => ['required_if:action,verify,return', 'string', 'max:1000'], 'submission_id' => ['required_if:action,verify,return', 'integer', 'min:1'], 'confirmed' => ['required_if:action,submit,verify,return', 'accepted_if:action,submit,verify,return'], 'batch_revision' => ['required', 'integer', 'min:0'], 'rows' => ['required_if:action,save', 'prohibited_if:action,submit,verify,return', 'array', 'min:1', 'max:1000'],
            'rows.*' => ['array:participant_subject_id,expected_revision,theory_mark,practical_mark,theory_absent,practical_absent'],
            'rows.*.participant_subject_id' => ['required', 'integer', 'min:1', 'distinct'], 'rows.*.expected_revision' => ['required', 'integer', 'min:0'],
            'rows.*.theory_mark' => ['nullable'], 'rows.*.practical_mark' => ['nullable'], 'rows.*.theory_absent' => ['sometimes', 'boolean'], 'rows.*.practical_absent' => ['sometimes', 'boolean']];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (array_diff(array_keys($this->all()), ['_token', ...array_keys($this->rules())]) !== []) {
                $validator->errors()->add('payload', 'Only approved marks fields may be supplied.');
            }
        });
    }
}
