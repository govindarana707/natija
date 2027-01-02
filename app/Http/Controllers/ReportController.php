<?php

namespace App\Http\Controllers;

use App\Models\SchoolProfile;
use App\Models\User;
use App\Services\Examinations\ExaminationMutation;
use App\Services\Results\AcademicReport;
use App\Services\Results\ResultSystem;
use App\Services\Spreadsheets\SafeWorkbook;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class ReportController extends Controller
{
    public function __invoke(Request $request, AcademicReport $service, SafeWorkbook $xlsx)
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        $data = $request->validate([
            'session_id' => 'nullable|integer|min:1', 'exam_id' => 'nullable|integer|min:1',
            'class_id' => 'nullable|integer|min:1', 'subject_id' => 'nullable|integer|min:1',
            'section_label' => 'nullable|string|max:40', 'page' => 'sometimes|integer|min:1|max:1000000',
            'export' => 'sometimes|in:xlsx', 'revision' => 'sometimes|size:64|string',
        ]);
        abort_if(array_diff(array_keys($request->query()), array_keys($data)), 422);
        $export = isset($data['export']);
        $report = DB::transaction(function () use ($request, $data, $service, $export) {
            $actor = $request->user();
            if ($export) {
                SchoolProfile::whereKey(1)->lockForUpdate()->firstOrFail();
                $actor = User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
                abort_unless($actor->role === 'Admin' && $actor->auth_version === $request->session()->get('staff_auth_version'), 403);
            }
            $report = $service->read($actor, $data);
            if ($export) {
                abort_unless($report['sources'] && hash_equals($report['revision'], $data['revision'] ?? ''), 409, 'Results changed. Refresh Reports before exporting.');
                app(ExaminationMutation::class)->audit($actor, 'export.reports', 'User', $actor->id, [
                    'scope' => $report['filters'], 'generations' => $report['sources'], 'students' => $report['summary'][0],
                ]);
            }

            return $report;
        });
        $system = $report['exam']?->result_system ?? 'GPA';
        $summary = ['Students', 'Pass', 'NG', 'Pass rate', $system === 'Percentage' ? 'Average percentage' : 'Average GPA'];
        $headers = [
            'Summary' => $summary,
            'Classes' => ['Class', 'Status', ...$summary],
            'Subjects' => $system === 'GPA'
                ? ['Subject', 'Credit hours', 'Students', 'Grades', 'Average grade point', 'Pass rate']
                : ['Subject', 'Full marks', ...($system === 'Percentage' ? ['Pass marks'] : []), 'Students', 'Average', 'Highest', 'Lowest', 'Pass rate'],
            'Merit' => ['Class', 'Cohort', 'Rank', 'Symbol', 'Student', 'Section', ...array_values(ResultSystem::metrics($system))],
        ];
        if ($export) {
            $book = $xlsx->tables([
                'Summary' => [$headers['Summary'], [$report['summary']]],
                'Classes' => [$headers['Classes'], $report['classRows']],
                'Subjects' => [$headers['Subjects'], $report['subjectRows']],
                'Merit' => [$headers['Merit'], $report['merit']],
            ], ['Version' => 'NATIJA-EXPORT-v1', 'Kind' => 'reports', 'Source' => 'Current verified and published results', 'Session' => $report['session']->label,
                'Examination' => $report['exam']->name, 'Scope' => $report['filters'], 'Sources' => $report['sources']]);

            return response($book)->header('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
                ->header('Content-Disposition', 'attachment; filename="academic-report.xlsx"')->header('Cache-Control', 'no-store, private');
        }

        $page = (int) ($data['page'] ?? 1);
        $merit = collect($report['merit']);
        $report['merit'] = (new LengthAwarePaginator($merit->forPage($page, 40), $merit->count(), 40, $page,
            ['path' => $request->url()]))->appends($report['filters']);
        abort_if($page > $report['merit']->lastPage(), 404);

        return response()->view('admin.reports', $report + ['headers' => $headers, 'hidePreviewNotice' => true,
            'preview' => ['school' => SchoolProfile::find(1)?->name ?? 'NATIJA', 'year' => $report['session']?->label ?? 'Not configured']])
            ->header('Cache-Control', 'private, no-store');
    }
}
