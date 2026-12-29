<?php

namespace App\Http\Requests;

use App\Models\Examination;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ConfigureExamSubjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Examination::class) ?? false;
    }

    public function rules(): array
    {
        $rules = ['credit_hours' => [$this->route('subject') ? 'prohibited' : 'required', 'numeric', 'gt:0', 'max:9999.99', 'regex:/^\d{1,4}(?:\.\d{1,2})?$/D'], 'expected_revision' => ['required', 'integer', 'min:1'], 'subject_id' => [$this->route('subject') ? 'prohibited' : 'required', 'integer', 'min:1'], 'subject_revision' => [$this->route('subject') ? 'required' : 'prohibited', 'integer', 'min:1'], 'mode' => ['required', Rule::in(['Theory', 'Practical', 'Both'])]];
        foreach (['theory' => 'Theory', 'practical' => 'Practical'] as $key => $mode) {
            $applies = in_array($this->input('mode'), [$mode, 'Both'], true);
            $rules[$key.'_max'] = [$applies ? 'required' : 'prohibited', 'nullable', 'regex:/^\d{1,6}(?:\.\d{1,2})?$/D', 'numeric', 'gt:0', 'max:999999.99'];
            $rules[$key.'_pass'] = [$applies ? 'required' : 'prohibited', 'nullable', 'regex:/^\d{1,6}(?:\.\d{1,2})?$/D', 'numeric', 'min:0', 'lte:'.$key.'_max'];
        }

        return $rules;
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function ($v) {
            if (array_diff(array_keys($this->all()), array_merge(['_token', '_method'], array_keys($this->rules())))) {
                $v->errors()->add('configuration', 'Unsupported subject configuration fields.');
            }
        });
    }
}
