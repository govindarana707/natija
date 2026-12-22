<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    abort_unless(app()->environment(['local', 'testing']), 404);

    return view('portal.home', ['preview' => require resource_path('data/admin-preview.php')]);
})->name('preview.home');

// Synthetic frontend preview only; real staff routes require authentication later.
Route::get('/admin/dashboard', function () {
    abort_unless(app()->environment(['local', 'testing']), 404);

    return view('admin.dashboard', ['preview' => require resource_path('data/admin-preview.php')]);
})->name('admin.dashboard');

Route::get('/admin/academic-sessions', function () {
    abort_unless(app()->environment(['local', 'testing']), 404);

    return view('admin.academic-sessions', ['preview' => require resource_path('data/admin-preview.php')]);
})->name('admin.academic-sessions');

Route::get('/admin/classes', function () {
    abort_unless(app()->environment(['local', 'testing']), 404);

    return view('admin.classes', ['preview' => require resource_path('data/admin-preview.php')]);
})->name('admin.classes');

Route::get('/admin/subjects', function () {
    abort_unless(app()->environment(['local', 'testing']), 404);

    return view('admin.subjects', ['preview' => require resource_path('data/admin-preview.php')]);
})->name('admin.subjects');

Route::get('/admin/students', function () {
    abort_unless(app()->environment(['local', 'testing']), 404);

    return view('admin.students', ['preview' => require resource_path('data/admin-preview.php')]);
})->name('admin.students');

Route::get('/admin/teachers', function () {
    abort_unless(app()->environment(['local', 'testing']), 404);

    return view('admin.teachers', ['preview' => require resource_path('data/admin-preview.php')]);
})->name('admin.teachers');

Route::get('/admin/teacher-assignments', function () {
    abort_unless(app()->environment(['local', 'testing']), 404);

    return view('admin.assignments', ['preview' => require resource_path('data/admin-preview.php')]);
})->name('admin.assignments');

Route::get('/admin/examinations', function () {
    abort_unless(app()->environment(['local', 'testing']), 404);

    return view('admin.examinations', ['preview' => require resource_path('data/admin-preview.php')]);
})->name('admin.examinations');

Route::get('/admin/marks-entry', function () {
    abort_unless(app()->environment(['local', 'testing']), 404);

    return view('admin.marks-entry', ['preview' => require resource_path('data/admin-preview.php')]);
})->name('admin.marks-entry');

Route::get('/admin/results', function () {
    abort_unless(app()->environment(['local', 'testing']), 404);

    return view('admin.results', ['preview' => require resource_path('data/admin-preview.php')]);
})->name('admin.results');

Route::get('/admin/reports', function () {
    abort_unless(app()->environment(['local', 'testing']), 404);

    return view('admin.reports', ['preview' => require resource_path('data/admin-preview.php')]);
})->name('admin.reports');

Route::get('/admin/marksheets', function () {
    abort_unless(app()->environment(['local', 'testing']), 404);

    return view('admin.marksheets', ['preview' => require resource_path('data/admin-preview.php')]);
})->name('admin.marksheets');

Route::get('/admin/settings', function () {
    abort_unless(app()->environment(['local', 'testing']), 404);

    return view('admin.settings', ['preview' => require resource_path('data/admin-preview.php')]);
})->name('admin.settings');

Route::get('/login', function () {
    abort_unless(app()->environment(['local', 'testing']), 404);

    return view('portal.login', ['preview' => require resource_path('data/admin-preview.php')]);
})->name('preview.login');

Route::get('/results', function () {
    abort_unless(app()->environment(['local', 'testing']), 404);

    return view('portal.results', ['preview' => require resource_path('data/admin-preview.php')]);
})->name('preview.results');

Route::get('/teacher/dashboard', function () {
    abort_unless(app()->environment(['local', 'testing']), 404);

    return view('teacher.dashboard', ['preview' => require resource_path('data/admin-preview.php')]);
})->name('teacher.dashboard');

Route::get('/teacher/classes', function () {
    abort_unless(app()->environment(['local', 'testing']), 404);

    return view('teacher.classes', ['preview' => require resource_path('data/admin-preview.php')]);
})->name('teacher.classes');

Route::get('/teacher/marks-entry', function () {
    abort_unless(app()->environment(['local', 'testing']), 404);

    return view('teacher.marks-entry', ['preview' => require resource_path('data/admin-preview.php')]);
})->name('teacher.marks-entry');

Route::get('/teacher/submitted-marks', function () {
    abort_unless(app()->environment(['local', 'testing']), 404);

    return view('teacher.submitted-marks', ['preview' => require resource_path('data/admin-preview.php')]);
})->name('teacher.submitted-marks');

Route::get('/teacher/profile', function () {
    abort_unless(app()->environment(['local', 'testing']), 404);

    return view('teacher.profile', ['preview' => require resource_path('data/admin-preview.php')]);
})->name('teacher.profile');
