<?php

namespace App\Http\Requests;

use App\Models\Enrollment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class WithdrawEnrollmentRequest extends FormRequest
{
    protected $errorBag = 'enrollment';

    public function authorize(): bool
    {
        return Gate::allows('create', Enrollment::class);
    }

    public function rules(): array
    {
        return ['confirmation' => ['required', 'accepted'], 'reason' => ['required', 'string', 'max:500'], 'expected_revision' => ['required', 'integer', 'min:1']];
    }

    public function withValidator(Validator $v): void
    {
        $v->after(function (Validator $v): void {
            if (array_diff(array_keys($this->all()), ['_token', ...array_keys($this->rules())]) !== []) {
                $v->errors()->add('payload', 'Only confirmation, reason and revision may be supplied.');
            }
        });
    }
}
