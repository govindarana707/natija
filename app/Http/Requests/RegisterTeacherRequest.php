<?php

namespace App\Http\Requests;

use App\Models\Teacher;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class RegisterTeacherRequest extends FormRequest
{
    protected $errorBag = 'teacherRegistration';

    protected function prepareForValidation(): void
    {
        foreach (array_keys($this->rules()) as $field) {
            $value = $this->input($field);
            if (is_string($value)) {
                $normalized = \Normalizer::normalize(trim($value), \Normalizer::FORM_C);
                $this->merge([$field => in_array($field, ['email', 'login_email', 'username'], true) ? mb_strtolower($normalized) : $normalized]);
            }
        }
    }

    public function authorize(): bool
    {
        return Gate::allows('create', Teacher::class);
    }

    public function rules(): array
    {
        $rules = [];
        foreach (['full_name' => 150, 'gender' => 30, 'phone' => 30, 'address' => 255, 'qualification' => 150, 'designation' => 100] as $key => $length) {
            $rules[$key] = ['required', 'string', 'max:'.$length, 'not_regex:/[\x00-\x1F\x7F]/u'];
        }

        return $rules + ['dob' => ['required', 'date', 'date_format:Y-m-d', 'before_or_equal:joining_date'], 'joining_date' => ['required', 'date', 'date_format:Y-m-d'], 'email' => ['nullable', 'email', 'max:254'],
            'username' => ['required', 'string', 'regex:/\A[!-?A-~]{3,50}\z/', Rule::unique('users', 'username')],
            'login_email' => ['nullable', 'email:rfc', 'max:254', Rule::unique('users', 'email')]];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (array_diff(array_keys($this->all()), ['_token', ...array_keys($this->rules())]) !== []) {
                $validator->errors()->add('payload', 'Only approved official profile fields may be supplied.');
            }
        });
    }
}
