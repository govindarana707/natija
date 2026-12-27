<?php

namespace App\Http\Requests;

use App\Models\Student;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class RegisterStudentRequest extends FormRequest
{
    protected $errorBag = 'studentRegistration';

    protected function prepareForValidation(): void
    {
        foreach (array_keys($this->rules()) as $field) {
            $value = $this->input($field);
            if (is_string($value)) {
                $this->merge([$field => $field === 'email' ? mb_strtolower(\Normalizer::normalize(trim($value), \Normalizer::FORM_C)) : \Normalizer::normalize(trim($value), \Normalizer::FORM_C)]);
            }
        }
    }

    public function authorize(): bool
    {
        return Gate::allows('create', Student::class);
    }

    public function rules(): array
    {
        $rules = [];
        foreach (['full_name' => 150, 'gender' => 30, 'guardian_name' => 150, 'guardian_contact' => 50, 'address' => 255] as $key => $max) {
            $rules[$key] = ['required', 'string', 'max:'.$max, 'not_regex:/[\x00-\x1F\x7F]/u'];
        }

        return $rules + ['dob' => ['required', 'date', 'date_format:Y-m-d', 'before_or_equal:admission_date'], 'admission_date' => ['required', 'date', 'date_format:Y-m-d'], 'student_contact' => ['nullable', 'string', 'max:50', 'not_regex:/[\x00-\x1F\x7F]/u'], 'email' => ['nullable', 'email', 'max:254']];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (array_diff(array_keys($this->all()), ['_token', ...array_keys($this->rules())]) !== []) {
                $validator->errors()->add('payload', 'Only approved identity/contact fields may be supplied.');
            }
        });
    }
}
