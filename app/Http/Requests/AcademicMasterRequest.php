<?php

namespace App\Http\Requests;

use App\Models\SchoolClass;
use App\Models\Subject;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class AcademicMasterRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->errorBag = $this->route('kind').'Master';
    }

    public function authorize(): bool
    {
        if (! in_array($this->route('kind'), ['class', 'subject'], true)) {
            return false;
        }
        $model = $this->route('kind') === 'class' ? SchoolClass::class : Subject::class;

        return $this->route('master') ? Gate::allows('update', $model::findOrFail($this->route('master'))) : Gate::allows('create', $model);
    }

    public function rules(): array
    {
        $rules = ['name' => ['required', 'string', 'max:'.($this->route('kind') === 'class' ? 60 : 150), 'not_regex:/[\x00-\x1F\x7F]/u']];

        return $this->route('kind') === 'subject' ? $rules + ['code' => ['required', 'string', 'max:30', 'not_regex:/[\x00-\x1F\x7F]/u']] : $rules + ['expected_revision' => [$this->route('master') ? 'required' : 'prohibited', 'integer', 'min:1'], 'session_id' => ['required', 'integer', 'min:1'], 'section_mode' => ['required', Rule::in(['Sectionless', 'Sectioned'])], 'display_order' => ['sometimes', 'integer', 'between:0,65535']];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function ($v) {
            if (array_diff(array_keys($this->all()), ['_token', '_method', ...array_keys($this->rules())])) {
                $v->errors()->add('payload', 'Unsupported academic fields.');
            }
        });
    }
}
