<?php

use App\Http\Controllers\ExaminationController;
use App\Http\Controllers\ExaminationWorkflowController;
use App\Http\Requests\ConfigureExamSubjectRequest;
use App\Http\Requests\CreateExaminationRequest;
use App\Models\Examination;
use App\Models\User;
use App\Services\Examinations\ConfigureExamination;
use App\Services\Examinations\CreateExamination;
use App\Services\Examinations\OperationalPreparationGate;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\Process\Process;

function ensureSchoolFixture(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

// Use the same route context, normalization, authorization and validation as the forms.
function schoolInput(string $path, array $fields, ?string $form = null): array|Request
{
    $request = Request::create('/admin/'.$path, 'POST', $fields);
    $route = app('router')->getRoutes()->match($request);
    $request->setRouteResolver(fn () => $route);
    $request->setUserResolver(fn () => Auth::user());
    $request->setLaravelSession(app('session.store'));

    if (! $form) {
        return $request;
    }

    return schoolForm($request, $form)->validated();
}

function schoolForm(Request $request, string $form): FormRequest
{
    $input = FormRequest::createFrom($request, new $form);
    $input->setContainer(app())->setRedirector(app('redirect'));
    $input->validateResolved();

    return $input;
}

function saveTeacherLogins(string $path, array $logins): void
{
    // Export-Clixml protects PSCredential passwords with the current Windows user's DPAPI key.
    $script = <<<'PS'
$ErrorActionPreference = 'Stop'
$records = [Console]::In.ReadToEnd() | ConvertFrom-Json
$accounts = foreach ($record in $records) {
    $secret = [Security.SecureString]::new()
    foreach ($letter in $record.password.ToCharArray()) { $secret.AppendChar($letter) }
    $secret.MakeReadOnly()
    [pscredential]::new($record.username, $secret)
}
$accounts | Export-Clixml -LiteralPath $env:NATIJA_CREDENTIAL_PATH -NoClobber
$check = @(Import-Clixml -LiteralPath $env:NATIJA_CREDENTIAL_PATH)
if ($check.Count -ne 5) { throw 'Account count mismatch' }
for ($i = 0; $i -lt 5; $i++) {
    if ($check[$i].UserName -cne $records[$i].username -or $check[$i].GetNetworkCredential().Password -cne $records[$i].password) {
        throw 'Credential check failed'
    }
}
PS;
    $process = new Process(['powershell.exe', '-NoProfile', '-NonInteractive', '-Command', $script], null, ['NATIJA_CREDENTIAL_PATH' => $path]);
    $process->setInput(json_encode($logins, JSON_THROW_ON_ERROR));
    ensureSchoolFixture($process->run() === 0, 'Private credential export failed.');
}

function scheduleTerminal(User $actor, int $sessionId, array $classes, array $subjects, ?string $practiceDay = null): Examination
{
    $exam = app(CreateExamination::class)->create($actor->id, $actor->auth_version, schoolInput('examinations', [
        'session_id' => $sessionId, 'name' => $practiceDay ? '2083 Synthetic Marks Practice' : 'First Terminal Examination', 'type_code' => 'Terminal',
        'starts_on' => $practiceDay ?? '2027-01-10', 'ends_on' => $practiceDay ?? '2027-01-14', 'symbol_bs_year' => 2083, 'class_ids' => $classes,
    ], CreateExaminationRequest::class));

    $url = "examinations/$exam->id";
    $cohorts = $exam->examClasses()->orderBy('class_id')->get();
    $revision = fn () => ['expected_revision' => $exam->refresh()->revision];
    foreach ($cohorts as $cohort) {
        foreach ($subjects as $index => $subject) {
            $input = schoolInput("$url/classes/$cohort->id/subjects", $revision() + [
                'subject_id' => $subject, 'credit_hours' => ['4', '4', '5', '4', '3'][$index],
                'mode' => 'Theory', 'theory_max' => '50', 'theory_pass' => '17.50',
            ], ConfigureExamSubjectRequest::class);
            app(ConfigureExamination::class)->subject($actor->id, $actor->auth_version, $exam->id, $cohort->id, null, $input);
        }
    }

    app(OperationalPreparationGate::class)->check($exam->refresh());
    $perform = function ($cohort, string $action, array $values) use ($url, $exam, $revision) {
        $request = schoolInput("$url/classes/$cohort->id/$action", $revision() + $values);
        app()->call([app(ExaminationWorkflowController::class), $action], [
            'request' => $request, 'exam' => (string) $exam->id, 'class' => (string) $cohort->id,
        ]);
    };
    $roster = fn ($cohort, $action) => $perform($cohort, 'roster', [
        'action' => $action, 'roster_revision' => $cohort->refresh()->roster_revision,
        'reason' => 'Reviewed compulsory coverage for 2083', 'confirmed' => 1,
    ]);

    // Scheduling and finalization validate the entire examination across classes.
    foreach ($cohorts as $cohort) {
        $roster($cohort, 'prepare');
    }
    foreach ($cohorts as $cohort) {
        foreach ($cohort->examSubjects()->orderBy('subject_id')->get() as $i => $paper) {
            $date = $practiceDay ?? '2027-01-'.(10 + $i);
            $start = $practiceDay ? CarbonImmutable::parse($date.' 08:00', 'Asia/Kathmandu')->addMinutes(90 * $i) : CarbonImmutable::parse($date.' 10:00', 'Asia/Kathmandu');
            $perform($cohort, 'schedule', [
                'schedule_revision' => $paper->schedule_revision ?? 0, 'exam_subject_id' => $paper->id,
                'starts_at' => $start->format('Y-m-d\TH:i:s'), 'ends_at' => $start->addMinutes($practiceDay ? 60 : 90)->format('Y-m-d\TH:i:s'),
                'location' => 'Room '.(100 + array_search($cohort->class_id, $classes, true)),
                'reason' => $practiceDay ? 'Synthetic same-day testing schedule' : 'First terminal morning timetable', 'confirmed' => 1,
            ]);
        }

    }
    foreach ($cohorts as $cohort) {
        $roster($cohort, 'finalize');
        foreach ($cohort->participants()->where('roster_status', 'Included')->orderBy('id')->get() as $participant) {
            $perform($cohort, 'symbols', ['mode' => 'Automatic', 'participant_id' => $participant->id, 'reason' => $practiceDay ? 'Synthetic testing registration' : 'First terminal registration', 'confirmed' => 1]);
        }
    }

    $request = schoolInput("$url/transition", $revision() + [
        'target' => 'Scheduled', 'reason' => 'Timetable, participants and symbols confirmed', 'confirmed' => 1,
    ]);
    app()->call([app(ExaminationController::class), 'transition'], ['request' => $request, 'exam' => (string) $exam->id]);

    return $exam->refresh();
}

const STAFF_2083 = [
    ['NEP', 'Nepali', 'sarita.nepali', 'Sarita Koirala', 'Female', '1987-03-18', 'M.Ed. Nepali'],
    ['ENG', 'English', 'nabin.english', 'Nabin Rai', 'Male', '1993-09-26', 'B.Ed. English'],
    ['MTH', 'Mathematics', 'anita.math', 'Anita Chaudhary', 'Female', '1991-07-04', 'M.Ed. Mathematics'],
    ['SCI', 'Science', 'roshan.science', 'Roshan Gurung', 'Male', '1989-10-12', 'B.Sc., B.Ed.'],
    ['SST', 'Social Studies', 'sushila.social', 'Sushila Shrestha', 'Female', '1985-05-22', 'M.A. Sociology, B.Ed.'],
];
