<?php

namespace App\Http\Requests;

use App\Models\SubjectOffering;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SubjectOfferingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', SubjectOffering::class);
    }

    public function rules(): array
    {
        return ['session_id' => ['required', 'integer', 'min:1', 'exists:academic_sessions,id'], 'class_offering_id' => ['required', 'integer', 'min:1', 'exists:class_offerings,id'], 'subject_id' => ['required', 'integer', 'min:1', 'exists:subjects,id'], 'requirement_kind' => ['required', Rule::in(['Compulsory', 'Optional'])], 'credit_hours' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:9999.99']];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (array_diff(array_keys($this->all()), ['_token', ...array_keys($this->rules())]) !== []) {
                $validator->errors()->add('payload', 'Unsupported curriculum fields.');
            }
        });
    }
}
