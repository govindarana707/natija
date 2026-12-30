<?php

namespace App\Http\Requests;

use App\Models\Examination;
use App\Services\Results\GradingRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ConfigureExamClassRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Examination::class) ?? false;
    }

    public function rules(): array
    {
        return ['expected_revision' => ['required', 'integer', 'min:1'], 'class_id' => ['required', 'integer', 'min:1'], 'grading_version' => ['sometimes', 'string', 'in:'.GradingRegistry::VERSION]];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function ($v) {
            if (array_diff(array_keys($this->all()), ['_token', 'expected_revision', 'class_id', 'grading_version'])) {
                $v->errors()->add('configuration', 'Unsupported class configuration fields.');
            }
        });
    }
}
