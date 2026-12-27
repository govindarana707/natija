<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class ActivateSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('activate', $this->route('session'));
    }

    public function rules(): array
    {
        return ['confirmation' => ['required', 'accepted']];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (array_diff(array_keys($this->all()), ['_token', 'confirmation']) !== []) {
                $validator->errors()->add('payload', 'Only explicit activation confirmation may be supplied.');
            }
        });
    }
}
