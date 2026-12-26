<?php

namespace App\Http\Requests;

use App\Models\AcademicSession;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreAcademicSessionRequest extends FormRequest
{
    protected $errorBag = 'sessionCreation';

    public function authorize(): bool
    {
        return Gate::allows('create', AcademicSession::class);
    }

    public function rules(): array
    {
        return [
            'label' => ['required', 'string', 'max:30', 'not_regex:/[\x00-\x1F\x7F]/u', Rule::unique('academic_sessions', 'label')],
            'starts_on' => ['required', 'date', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (array_diff(array_keys($this->all()), ['_token', 'label', 'starts_on', 'ends_on']) !== []) {
                $validator->errors()->add('payload', 'Only the session label and AD dates may be supplied. New sessions are always Planned.');
            }
        });
    }
}
