<?php

namespace App\Http\Requests;

use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Subject;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class AcademicMasterRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->errorBag = $this->route('kind').'Master';
    }

    public function authorize(): bool
    {
        $model = match ($this->route('kind')) {
            'class' => SchoolClass::class, 'subject' => Subject::class, default => Section::class
        };

        return $this->route('master')
            ? Gate::allows('update', $model::findOrFail($this->route('master')))
            : Gate::allows('create', $model);
    }

    public function rules(): array
    {
        return ['code' => $this->route('kind') === 'subject' ? ['required', 'string', 'max:30', 'not_regex:/[\x00-\x1F\x7F]/u'] : ['prohibited'], 'name' => ['required', 'string', 'max:'.($this->route('kind') === 'class' ? 60 : ($this->route('kind') === 'subject' ? 150 : 40)), 'not_regex:/[\x00-\x1F\x7F]/u'],
            'display_order' => $this->route('kind') === 'class' ? ['sometimes', 'required', 'integer', 'between:0,65535'] : ['prohibited']];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $fields = ['_token', 'name'];
            if ($this->route('kind') === 'subject') {
                $fields[] = 'code';
            }
            if ($this->isMethod('PATCH')) {
                $fields[] = '_method';
            }
            if ($this->route('kind') === 'class') {
                $fields[] = 'display_order';
            }
            if (array_diff(array_keys($this->all()), $fields) !== []) {
                $validator->errors()->add('payload', 'Unsupported master fields.');
            }
        });
    }
}
