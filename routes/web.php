<?php

use App\Http\Controllers\AcademicSessionController;
use App\Http\Controllers\AcademicStructureController;
use App\Http\Controllers\EnrollmentLifecycleController;
use App\Http\Controllers\ExaminationConfigurationController;
use App\Http\Controllers\ExaminationController;
use App\Http\Controllers\ExaminationWorkflowController;
use App\Http\Controllers\ExamTypeController;
use App\Http\Controllers\LifecycleConfigurationController;
use App\Http\Controllers\LookupKeyMaintenanceController;
use App\Http\Controllers\MarksEntryController;
use App\Http\Controllers\MarksheetPdfController;
use App\Http\Controllers\MarksWorkbookController;
use App\Http\Controllers\PublicResultController;
use App\Http\Controllers\ResultController;
use App\Http\Controllers\SpreadsheetExportController;
use App\Http\Controllers\StaffAccountController;
use App\Http\Controllers\StaffPasswordController;
use App\Http\Controllers\StaffSessionController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\SubjectController;
use App\Http\Controllers\TeacherAssignmentController;
use App\Http\Controllers\TeacherController;
use App\Http\Controllers\TeacherExaminationController;
use App\Http\Controllers\TeacherMarksSubmissionController;
use App\Http\Controllers\TeacherProfileController;
use App\Http\Controllers\TeacherRosterController;
use App\Http\Middleware\EnsureStaffRole;
use App\Http\Middleware\EnsureStaffSession;
use Illuminate\Support\Facades\Route;

Route::get('/', [PublicResultController::class, 'index'])->name('preview.home');

// Authenticated synthetic staff previews remain restricted to local/testing.
Route::get('/admin/dashboard', function () {
    abort_unless(app()->environment(['local', 'testing']), 404);

    return view('admin.dashboard', ['preview' => require resource_path('data/admin-preview.php')]);
})->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->name('admin.dashboard');

Route::middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->group(function () {
    Route::get('/admin/academic-sessions/{session}/edit', [AcademicSessionController::class, 'edit'])->name('admin.academic-sessions.edit');
    Route::patch('/admin/academic-sessions/{session}', [AcademicSessionController::class, 'update'])->name('admin.academic-sessions.update');
    Route::post('/admin/academic-sessions/{session}/activate', [AcademicSessionController::class, 'activate'])->name('admin.academic-sessions.activate');
});

Route::post('/admin/academic-sessions', [AcademicSessionController::class, 'store'])
    ->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->name('admin.academic-sessions.store');

Route::get('/admin/academic-sessions', [AcademicSessionController::class, 'index'])
    ->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->name('admin.academic-sessions');

Route::middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->group(function () {
    Route::post('/admin/class-offerings', [AcademicStructureController::class, 'placement'])->name('admin.offerings.store');
    Route::post('/admin/class-offerings/{offering}/cohorts', [AcademicStructureController::class, 'placement'])->whereNumber('offering')->name('admin.cohorts.store');
    Route::get('/admin/classes', [AcademicStructureController::class, 'index'])->name('admin.classes');
    Route::post('/admin/academic-masters/{kind}', [AcademicStructureController::class, 'save'])->whereIn('kind', ['class', 'section', 'subject'])->name('admin.masters.store');
    Route::get('/admin/academic-masters/{kind}/{master}/edit', [AcademicStructureController::class, 'edit'])->whereIn('kind', ['class', 'section'])->whereNumber('master')->name('admin.masters.edit');
    Route::patch('/admin/academic-masters/{kind}/{master}', [AcademicStructureController::class, 'save'])->whereIn('kind', ['class', 'section', 'subject'])->whereNumber('master')->name('admin.masters.update');
});

Route::get('/teacher/academic-scope', [AcademicStructureController::class, 'teacherScope'])
    ->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Teacher'])->name('teacher.academic-scope');

Route::get('/admin/subjects', [SubjectController::class, 'index'])->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->name('admin.subjects');
Route::get('/admin/subjects/{subject}/edit', [SubjectController::class, 'index'])->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->name('admin.subjects.edit');

Route::get('/admin/students', [StudentController::class, 'index'])->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->name('admin.students');
Route::get('/admin/students/{student}', [StudentController::class, 'index'])->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->whereNumber('student')->name('admin.students.show');

Route::get('/admin/teachers', [TeacherController::class, 'index'])->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->name('admin.teachers');
Route::get('/admin/teachers/{teacher}', [TeacherController::class, 'index'])->whereNumber('teacher')->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->name('admin.teachers.show');

Route::get('/admin/teacher-assignments/create', [TeacherAssignmentController::class, 'create'])->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->name('admin.assignments.create');
Route::post('/admin/teacher-assignments', [TeacherAssignmentController::class, 'store'])->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->name('admin.assignments.store');
Route::get('/admin/teacher-assignments', [TeacherAssignmentController::class, 'index'])->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->name('admin.assignments');

Route::middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->group(function () {
    Route::get('/admin/examinations', [ExaminationController::class, 'index'])->name('admin.examinations');
    Route::post('/admin/examinations', [ExaminationController::class, 'store'])->name('admin.examinations.store');
    Route::get('/admin/examinations/{exam}', [ExaminationController::class, 'show'])->whereNumber('exam')->name('admin.examinations.show');
    Route::post('/admin/examinations/{exam}/classes', [ExaminationConfigurationController::class, 'addClass'])->whereNumber('exam')->name('admin.examinations.classes.store');
    Route::post('/admin/examinations/{exam}/classes/{examClass}/subjects', [ExaminationConfigurationController::class, 'subject'])->whereNumber('exam')->whereNumber('examClass')->name('admin.examinations.subjects.store');
    Route::patch('/admin/examinations/{exam}/classes/{examClass}/subjects/{subject}', [ExaminationConfigurationController::class, 'subject'])->whereNumber('exam')->whereNumber('examClass')->whereNumber('subject')->name('admin.examinations.subjects.update');
});

Route::get('/admin/marks-entry', [MarksEntryController::class, 'index'])->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->name('admin.marks-entry');

Route::get('/admin/results', [ResultController::class, 'index'])->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->name('admin.results');

Route::get('/admin/reports', function () {
    abort_unless(app()->environment(['local', 'testing']), 404);

    return view('admin.reports', ['preview' => require resource_path('data/admin-preview.php')]);
})->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->name('admin.reports');

Route::get('/admin/marksheets', function () {
    abort_unless(app()->environment(['local', 'testing']), 404);

    return view('admin.marksheets', ['preview' => require resource_path('data/admin-preview.php')]);
})->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->name('admin.marksheets');

Route::get('/admin/settings', function () {
    abort_unless(app()->environment(['local', 'testing']), 404);

    return view('admin.settings', ['preview' => require resource_path('data/admin-preview.php')]);
})->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->name('admin.settings');

Route::get('/login', [StaffSessionController::class, 'create'])->middleware('guest')->name('preview.login');
Route::post('/login', [StaffSessionController::class, 'store'])->middleware(['guest', 'throttle:staff-login'])->name('staff.login');
Route::middleware(['auth', EnsureStaffSession::class])->group(function () {
    Route::get('/staff/password', [StaffPasswordController::class, 'edit'])->name('staff.password.edit');
    Route::post('/staff/password', [StaffPasswordController::class, 'update'])->middleware('throttle:6,1')->name('staff.password.update');
    Route::get('/staff', [StaffSessionController::class, 'home'])->name('staff.home');
    Route::get('/staff/password-change-required', [StaffSessionController::class, 'passwordRequired'])->name('staff.password-required');
    Route::post('/logout', [StaffSessionController::class, 'destroy'])->name('staff.logout');
});

Route::get('/results', [PublicResultController::class, 'index'])->name('preview.results');
Route::post('/results', [PublicResultController::class, 'lookup'])->middleware('throttle:public-results')->name('results.lookup');
Route::get('/results/view', [PublicResultController::class, 'show'])->middleware('throttle:public-results')->name('results.show');

Route::get('/teacher/dashboard', function () {
    abort_unless(app()->environment(['local', 'testing']), 404);

    return view('teacher.dashboard', ['preview' => require resource_path('data/admin-preview.php')]);
})->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Teacher'])->name('teacher.dashboard');

Route::get('/teacher/classes', [TeacherRosterController::class, 'index'])->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Teacher'])->name('teacher.classes');
Route::get('/teacher/classes/{assignment}/roster', [TeacherRosterController::class, 'roster'])->whereNumber('assignment')->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Teacher'])->name('teacher.roster');

Route::get('/teacher/marks-entry', [MarksEntryController::class, 'index'])->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Teacher'])->name('teacher.marks-entry');

Route::get('/teacher/submitted-marks', [TeacherMarksSubmissionController::class, 'index'])->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Teacher'])->name('teacher.submitted-marks');

Route::get('/teacher/profile', [TeacherProfileController::class, 'show'])->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Teacher'])->name('teacher.profile');

Route::middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->group(function () {
    Route::get('/staff/accounts', [StaffAccountController::class, 'index'])->name('staff.accounts');
    Route::post('/staff/accounts', [StaffAccountController::class, 'store'])->middleware('throttle:6,1')->name('staff.accounts.store');
    Route::post('/staff/accounts/{user}/reset', [StaffAccountController::class, 'reset'])->whereNumber('user')->middleware('throttle:6,1')->name('staff.accounts.reset');
    Route::post('/staff/accounts/{user}/status', [StaffAccountController::class, 'status'])->whereNumber('user')->name('staff.accounts.status');
});

Route::post('/admin/subject-offerings', [SubjectController::class, 'storeOffering'])->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->name('admin.subject-offerings.store');

Route::get('/admin/students/create', [StudentController::class, 'create'])->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->name('admin.students.create');
Route::post('/admin/students', [StudentController::class, 'store'])->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->name('admin.students.store');

Route::post('/admin/students/{student}/enrollments', [StudentController::class, 'enroll'])->whereNumber('student')->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->name('admin.students.enroll');
Route::post('/admin/students/{student}/enrollments/{enrollment}/activate', [StudentController::class, 'enroll'])->whereNumber('student')->whereNumber('enrollment')->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->name('admin.students.enrollment.activate');

Route::get('/admin/students/{student}/correct', [StudentController::class, 'correctionForm'])->whereNumber('student')->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->name('admin.students.correct');
Route::patch('/admin/students/{student}/identity', [StudentController::class, 'correct'])->whereNumber('student')->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->name('admin.students.identity.update');

Route::post('/admin/students/{student}/enrollments/{enrollment}/withdraw', [StudentController::class, 'withdraw'])->whereNumber('student')->whereNumber('enrollment')->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->name('admin.students.enrollment.withdraw');

Route::get('/admin/teachers/create', [TeacherController::class, 'create'])->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->name('admin.teachers.create');
Route::post('/admin/teachers', [TeacherController::class, 'store'])->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->name('admin.teachers.store');
Route::middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->group(function () {
    Route::get('/admin/exam-types', [ExamTypeController::class, 'index'])->name('admin.exam-types');
    Route::post('/admin/exam-types', [ExamTypeController::class, 'save'])->name('admin.exam-types.store');
    Route::get('/admin/exam-types/{type}/edit', [ExamTypeController::class, 'index'])->whereNumber('type')->name('admin.exam-types.edit');
    Route::patch('/admin/exam-types/{type}', [ExamTypeController::class, 'save'])->whereNumber('type')->name('admin.exam-types.update');
});

Route::post('/admin/teacher-assignments/{assignment}/lifecycle', [TeacherAssignmentController::class, 'lifecycle'])->whereNumber('assignment')->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->name('admin.assignments.lifecycle');

Route::middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->group(function () {
    Route::get('/admin/examinations/{exam}/classes/{class}/workflow', [ExaminationWorkflowController::class, 'show'])->whereNumber('exam')->whereNumber('class')->name('admin.examinations.workflow');
    Route::post('/admin/examinations/{exam}/classes/{class}/roster', [ExaminationWorkflowController::class, 'roster'])->whereNumber('exam')->whereNumber('class')->name('admin.examinations.roster');
});
Route::post('/admin/examinations/{exam}/classes/{class}/schedule', [ExaminationWorkflowController::class, 'schedule'])->whereNumber('exam')->whereNumber('class')->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->name('admin.examinations.schedule');

Route::post('/admin/examinations/{exam}/classes/{class}/symbols', [ExaminationWorkflowController::class, 'symbols'])->whereNumber('exam')->whereNumber('class')->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->name('admin.examinations.symbols');

Route::middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Teacher'])->group(function () {
    Route::get('/teacher/examinations', [TeacherExaminationController::class, 'index'])->name('teacher.examinations');
    Route::get('/teacher/examinations/{assignment}/subjects/{subject}/roster', [TeacherExaminationController::class, 'roster'])->whereNumber('assignment')->whereNumber('subject')->name('teacher.examinations.roster');
});

Route::post('/admin/grading-policies/initial', [ExaminationController::class, 'provisionGradingPolicy'])->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->name('admin.grading.initial');

Route::post('/admin/examinations/{exam}/transition', [ExaminationController::class, 'transition'])->whereNumber('exam')->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->name('admin.examinations.transition');

Route::post('/admin/marks-entry', [MarksEntryController::class, 'save'])->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->name('admin.marks-entry.save');
Route::post('/teacher/marks-entry', [MarksEntryController::class, 'save'])->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Teacher'])->name('teacher.marks-entry.save');

Route::get('/teacher/submitted-marks/{submission}', [TeacherMarksSubmissionController::class, 'show'])->whereNumber('submission')->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Teacher'])->name('teacher.submitted-marks.show');

Route::post('/admin/results/process', [ResultController::class, 'process'])->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->name('admin.results.process');
Route::post('/admin/results/{run}/verify', [ResultController::class, 'verify'])->whereNumber('run')->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->name('admin.results.verify');

Route::post('/admin/results/publication', [ResultController::class, 'publication'])->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->name('admin.results.publication');

foreach (['admin' => 'Admin', 'teacher' => 'Teacher'] as $portal => $role) {
    Route::middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':'.$role])->group(function () use ($portal) {
        Route::post('/'.$portal.'/marks-xlsx/template', [MarksWorkbookController::class, 'template'])->middleware('throttle:10,1,marks-template')->name($portal.'.marks.xlsx.template');
        Route::post('/'.$portal.'/marks-xlsx/upload', [MarksWorkbookController::class, 'upload'])->middleware('throttle:6,1,marks-upload')->name($portal.'.marks.xlsx.upload');
    });
}
Route::middleware(['auth', EnsureStaffSession::class, 'throttle:20,1,marks-import'])->group(function () {
    Route::get('/staff/marks-imports/{import}', [MarksWorkbookController::class, 'show'])->whereNumber('import')->name('marks.import.show');
    Route::post('/staff/marks-imports/{import}/apply', [MarksWorkbookController::class, 'apply'])->whereNumber('import')->name('marks.import.apply');
    Route::post('/staff/marks-imports/{import}/cancel', [MarksWorkbookController::class, 'cancel'])->whereNumber('import')->name('marks.import.cancel');
});

Route::get('/admin/exports/{kind}', [SpreadsheetExportController::class, 'download'])->whereIn('kind', ['students', 'marks', 'results', 'merit'])->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin', 'throttle:10,1,exports'])->name('admin.exports');
Route::get('/teacher/exports/{kind}', [SpreadsheetExportController::class, 'download'])->whereIn('kind', ['students', 'marks'])->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Teacher', 'throttle:10,1,exports'])->name('teacher.exports');

Route::get('/results/pdf', [MarksheetPdfController::class, 'student'])->middleware('throttle:public-results')->name('results.pdf');
Route::get('/admin/marksheets/{result}/pdf', [MarksheetPdfController::class, 'admin'])->whereNumber('result')->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin', 'throttle:10,1,marksheet-pdf'])->name('admin.marksheets.pdf');

Route::middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->group(function () {
    Route::get('/admin/lifecycle-configuration', [LifecycleConfigurationController::class, 'index'])->name('admin.lifecycle-configuration');
    Route::post('/admin/lifecycle-configuration', [LifecycleConfigurationController::class, 'store'])->name('admin.lifecycle-configuration.store');
});

Route::post('/admin/academic-sessions/{session}/close', [AcademicSessionController::class, 'close'])->whereNumber('session')->middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->name('admin.academic-sessions.close');

Route::middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->group(function () {
    Route::get('/admin/enrollment-lifecycle', [EnrollmentLifecycleController::class, 'index'])->name('admin.enrollment-lifecycle');
    Route::post('/admin/enrollment-lifecycle/preview', [EnrollmentLifecycleController::class, 'preview'])->name('admin.enrollment-lifecycle.preview');
    Route::post('/admin/enrollment-lifecycle/apply', [EnrollmentLifecycleController::class, 'apply'])->name('admin.enrollment-lifecycle.apply');
});

Route::middleware(['auth', EnsureStaffSession::class, EnsureStaffRole::class.':Admin'])->group(function () {
    Route::get('/admin/lookup-keys', [LookupKeyMaintenanceController::class, 'index'])->name('admin.lookup-keys');
    Route::post('/admin/lookup-keys', [LookupKeyMaintenanceController::class, 'apply'])->middleware('throttle:6,1')->name('admin.lookup-keys.apply');
});
