<?php

namespace App\Http\Requests;

use App\Models\Enrollment;
use App\Support\SectionLabel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StudentEnrollmentRequest extends FormRequest
{
    protected $errorBag = 'enrollment';

    public function authorize(): bool
    {
        return Gate::allows('create', Enrollment::class);
    }

    protected function prepareForValidation(): void
    {
        if ($this->exists('section_label')) {
            $this->merge(['section_label' => SectionLabel::normalize($this->input('section_label'))]);
        }
    }

    public function rules(): array
    {
        if ($this->route('enrollment')) {
            return ['confirmation' => ['required', 'accepted']];
        }

        return ['session_id' => ['required', 'integer', 'min:1'], 'class_id' => ['required', 'integer', 'min:1'], 'section_label' => ['present', 'string', 'max:40'], 'starts_on' => ['required', 'date', 'date_format:Y-m-d'], 'roll_mode' => ['required', Rule::in(['Manual', 'Automatic'])], 'roll_number' => $this->input('roll_mode') === 'Manual' ? ['required', 'string', 'regex:/^[1-9][0-9]{0,3}$/D'] : ['prohibited'], 'change_reason' => ['required', 'string', 'max:500']];
    }

    public function withValidator(Validator $v): void
    {
        $v->after(function (Validator $v): void {
            if (array_diff(array_keys($this->all()), ['_token', ...array_keys($this->rules())]) !== []) {
                $v->errors()->add('payload', 'Unsupported enrollment fields.');
            }
        });
    }
}
