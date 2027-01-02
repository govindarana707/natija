<?php

namespace App\Http\Controllers;

use App\Models\SchoolProfile;
use App\Services\Results\ClassTeacherResults;
use App\Services\Results\ResultDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ClassTeacherResultController extends Controller
{
    public function index(Request $request, string $assignment, ClassTeacherResults $access, ResultDocument $documents)
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        $data = $request->validate(['exam_class_id' => ['nullable', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
            'merit_page' => ['sometimes', 'integer', 'min:1', 'max:1000000'], 'grade_sheet' => ['nullable', 'integer', 'min:1']]);
        abort_if(array_diff(array_keys($request->query()), array_keys($data)), 422);

        return DB::transaction(function () use ($request, $assignment, $access, $data, $documents) {
            $actor = $request->user();
            $scope = $access->assignment($actor, (int) $assignment);
            $exams = $access->examinations($scope)->orderByDesc('verified_at')->orderByDesc('id')->get();
            $selected = isset($data['exam_class_id']) ? $exams->find($data['exam_class_id']) : $exams->first();
            abort_if(isset($data['exam_class_id']) && ! $selected, 404);
            $records = $merit = null;
            if ($selected) {
                $query = $access->students($actor, $scope)->where('exam_class_id', $selected->id);
                $records = (clone $query)->orderBy('participant_id')->paginate(20)->appends(collect($data)->except('grade_sheet')->all());
                $merit = $query->where('result_status', 'Pass')->whereNotNull('rank_number')
                    ->orderBy('comparability_signature')->orderBy('rank_number')->orderBy('participant_id')
                    ->paginate(20, ['*'], 'merit_page')->appends(collect($data)->except('grade_sheet')->all())->fragment('merit');
                abort_if($records->currentPage() > $records->lastPage() || $merit->currentPage() > $merit->lastPage(), 404);
            }
            $gradeSheet = null;
            if (isset($data['grade_sheet'])) {
                abort_unless($selected?->examination->result_system === 'GPA' && $records, 404);
                $record = $records->getCollection()->firstWhere('id', $data['grade_sheet']);
                abort_unless($record, 404);
                $gradeSheet = $documents->project($record, 'Preview');
            }
            $preview = ['school' => SchoolProfile::find(1)?->name ?? 'NATIJA', 'year' => $scope->schoolClass->session->label];

            return response()->view('teacher.class-results', compact('scope', 'exams', 'selected', 'records', 'merit', 'preview', 'gradeSheet')
                + ['hidePreviewNotice' => true])->header('Cache-Control', 'private, no-store');
        });
    }
}
