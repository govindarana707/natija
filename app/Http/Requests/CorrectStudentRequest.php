<?php

namespace App\Http\Requests;

use App\Models\Student;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class CorrectStudentRequest extends RegisterStudentRequest
{
    protected $errorBag = 'studentCorrection';

    public function authorize(): bool
    {
        if (! Gate::allows('access-admin-portal')) {
            return false;
        }

        return Gate::allows('correct', Student::findOrFail($this->route('student')));
    }

    public function rules(): array
    {
        return parent::rules() + ['reason' => ['required', 'string', 'max:500'], 'expected_revision' => ['required', 'integer', 'min:1']];
    }

    public function withValidator(Validator $v): void
    {
        $v->after(function (Validator $v): void {
            if (array_diff(array_keys($this->all()), ['_token', '_method', ...array_keys($this->rules())]) !== []) {
                $v->errors()->add('payload', 'Only approved correction fields are allowed. Permanent identifiers and status cannot change.');
            }
        });
    }
}
