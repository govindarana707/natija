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
        if ($this->has('selected') || $this->has('versions')) {
            $ids = $this->input('selected');
            $versions = $this->input('versions');
            if (is_array($ids) && is_array($versions) && count($ids) <= 1000 && ! $this->exists('rows') && $this->input('action') !== 'save') {
                $this->merge(['rows' => array_map(fn ($id) => ['mark_id' => $id, 'expected_revision' => is_scalar($id) ? ($versions[$id] ?? null) : null], $ids)]);
                $this->getInputSource()->remove('selected');
                $this->getInputSource()->remove('versions');
            }
        }
        if ($this->exists('section_label')) {
            $this->merge(['section_label' => SectionLabel::normalize($this->input('section_label'))]);
        }
    }

    public function rules(): array
    {
        $rules = [];
        foreach (['exam_id', 'class_id', 'exam_subject_id', 'expected_exam_revision', 'configuration_revision', 'roster_revision', 'source_revision'] as $key) {
            $rules[$key] = ['required', 'integer', 'min:1'];
        }

        return $rules + [
            'section_label' => ['present', 'string', 'max:40'],
            'action' => ['required', Rule::in(['save', 'submit', 'return', 'verify', 'correct'])],
            'reason' => ['required_if:action,verify,return,correct', 'nullable', 'string', 'max:1000'],
            'confirmed' => [$this->input('action') === 'save' ? 'prohibited' : 'accepted'],
            'rows' => ['required', 'array', 'min:1', 'max:1000'],
            'rows.*' => [$this->input('action') === 'save' ? 'array:mark_id,expected_revision,theory_mark,practical_mark,theory_absent,practical_absent' : 'array:mark_id,expected_revision'],
            'rows.*.mark_id' => ['required', 'integer', 'min:1', 'distinct'],
            'rows.*.expected_revision' => ['required', 'integer', 'min:0'],
            'rows.*.theory_mark' => ['nullable'], 'rows.*.practical_mark' => ['nullable'],
            'rows.*.theory_absent' => ['sometimes', 'boolean'], 'rows.*.practical_absent' => ['sometimes', 'boolean'],
        ];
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
