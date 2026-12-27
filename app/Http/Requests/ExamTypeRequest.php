<?php

namespace App\Http\Requests;

use App\Models\ExamType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class ExamTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        if (! Gate::allows('create', ExamType::class)) {
            return false;
        }

        return ! $this->route('type') || Gate::allows('update', ExamType::findOrFail($this->route('type')));
    }

    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:60', 'not_regex:/[\x00-\x1F\x7F]/u']];
    }

    public function withValidator(Validator $v): void
    {
        $v->after(function (Validator $v): void {
            if (array_diff(array_keys($this->all()), ['_token', '_method', 'name']) !== []) {
                $v->errors()->add('payload', 'Only the examination type name may be supplied.');
            }
        });
    }
}
