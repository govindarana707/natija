<?php

namespace App\Http\Controllers;

use App\Authorization\AcademicRecordReads;
use App\Models\AcademicSession;
use App\Models\SchoolProfile;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class TeacherProfileController extends Controller
{
    public function show(Request $request): View
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        Gate::authorize('access-teacher-portal');
        Gate::authorize('view', $request->user());
        $profile = AcademicRecordReads::query(Teacher::class, $request->user())->first();
        abort_unless($profile, 403);
        Gate::authorize('view', $profile);
        $account = User::whereKey($request->user()->id)->select(['username', 'email', 'role', 'status'])->firstOrFail();

        return view('teacher.profile', compact('profile', 'account') + [
            'preview' => ['school' => SchoolProfile::find(1)?->name ?? 'NATIJA', 'year' => AcademicSession::where('status', 'Active')->value('label') ?? 'Not set'],
        ]);
    }
}
