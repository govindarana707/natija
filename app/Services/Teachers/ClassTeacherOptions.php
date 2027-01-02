<?php

namespace App\Services\Teachers;

use App\Models\SchoolClass;
use App\Models\Teacher;
use Illuminate\Database\Eloquent\Builder;

final class ClassTeacherOptions
{
    public static function offerings(): Builder
    {
        return SchoolClass::where('status', 'Active')->whereHas('session', fn ($q) => $q->where('status', 'Active'))
            ->orderBy('display_order')->orderBy('id')->select(['id', 'name', 'session_id', 'section_mode']);
    }

    public static function teachers(): Builder
    {
        return Teacher::select(['id', 'teacher_code', 'full_name'])->where('employment_status', 'Active')->orderBy('full_name')->orderBy('id')->limit(500);
    }
}
