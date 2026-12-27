<?php

namespace App\Http\Requests;

use App\Models\ClassOffering;
use App\Models\Cohort;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class AcademicPlacementRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->errorBag = $this->route('offering') ? 'cohort' : 'offering';
        if ($this->route('offering')) {
            $this->session()->flash('cohortEditor', (int) $this->route('offering'));
        }
    }

    public function authorize(): bool
    {
        return Gate::allows('create', $this->route('offering') ? Cohort::class : ClassOffering::class);
    }

    public function rules(): array
    {
        $rules = ['session_id' => ['required', 'integer', 'min:1', 'exists:academic_sessions,id']];

        return $this->route('offering') ? $rules + ['section_id' => ['present', 'nullable', 'integer', 'min:1', 'exists:sections,id']]
            : $rules + ['class_id' => ['required', 'integer', 'min:1', 'exists:classes,id'], 'section_mode' => ['required', Rule::in(['Sectionless', 'Sectioned'])]];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $allowed = $this->route('offering') ? ['_token', 'session_id', 'section_id'] : ['_token', 'session_id', 'class_id', 'section_mode'];
            if (array_diff(array_keys($this->all()), $allowed) !== []) {
                $validator->errors()->add('payload', 'Unsupported academic scope fields.');
            }
        });
    }
}
