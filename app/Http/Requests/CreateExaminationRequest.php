<?php

namespace App\Http\Requests;

use App\Models\Examination;
use App\Services\Results\GradingRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class CreateExaminationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Examination::class) ?? false;
    }

    public function rules(): array
    {
        return ['result_system' => ['sometimes', 'string', Rule::in(Examination::RESULT_SYSTEMS)], 'name' => ['required', 'string', 'max:150', 'not_regex:/[\x00-\x1F\x7F]/u'], 'session_id' => ['required', 'integer', 'min:1'], 'type_code' => ['required', 'string', Rule::in(config('examinations.types'))], 'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before_or_equal:9999-12-31'], 'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on', 'before_or_equal:9999-12-31'], 'symbol_bs_year' => ['required', 'integer', 'between:1000,9999'], 'class_ids' => ['required', 'array', 'min:1', 'max:100'], 'class_ids.*' => ['required', 'integer', 'min:1', 'distinct'], 'grading_version' => ['sometimes', 'string', 'in:'.GradingRegistry::VERSION]];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function ($v) {
            if (array_diff(array_keys($this->all()), array_merge(['_token'], array_keys($this->rules())))) {
                $v->errors()->add('examination', 'Unsupported examination fields.');
            }
        });
    }
}
