<?php

namespace App\Http\Controllers;

use App\Models\Mark;
use App\Models\MarksImport;
use App\Models\SchoolProfile;
use App\Models\User;
use App\Services\Examinations\ExaminationMutation;
use App\Services\Spreadsheets\MarksWorkbook;
use App\Support\SectionLabel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class MarksWorkbookController extends Controller
{
    private function guard(): void
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
    }

    private function scope(Request $request, bool $upload = false): array
    {
        $this->guard();
        $rules = [];
        foreach (['exam_id', 'class_id', 'exam_subject_id', 'expected_exam_revision', 'configuration_revision', 'roster_revision'] as $key) {
            $rules[$key] = ['required', 'integer', 'min:1'];
        }
        $request->merge(['section_label' => SectionLabel::normalize($request->input('section_label'))]);
        $rules['section_label'] = ['present', 'string', 'max:40'];
        $rules['source_revision'] = ['required', 'integer', 'min:0'];
        if ($upload) {
            $rules += ['file' => ['required', 'file', 'max:4883'], 'request_key' => ['required', 'uuid']];
        }
        $data = $request->validate($rules);
        abort_if(array_diff(array_keys($request->all()), ['_token', ...array_keys($rules)]), 422);

        return $data;
    }

    public function template(Request $request, MarksWorkbook $service)
    {
        $scope = $this->scope($request);
        $bytes = $service->template($request->user()->id, $request->session()->get('staff_auth_version'), $scope);

        return response($bytes)->header('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')->header('Content-Disposition', 'attachment; filename="marks-template.xlsx"')->header('Cache-Control', 'no-store, private');
    }

    private function authorized(Request $request, int $id): MarksImport
    {
        $this->guard();
        $import = MarksImport::findOrFail($id);
        abort_unless($request->user()->role === 'Admin' || $import->requested_by === $request->user()->id, 403);
        Gate::authorize('enter', [Mark::class, $import->examSubject, $import->section_label]);

        return $import;
    }

    public function upload(Request $request, MarksWorkbook $service)
    {
        $data = $this->scope($request, true);
        $existing = MarksImport::where('requested_by', $request->user()->id)->where('request_key', strtolower($data['request_key']))->first();
        if ($existing) {
            $this->authorized($request, $existing->id);
            foreach (['exam_id', 'class_id', 'section_label', 'exam_subject_id'] as $key) {
                abort_unless($key === 'section_label' ? (string) $data[$key] === (string) $existing->metadata_snapshot['apply_scope'][$key] : (int) $data[$key] === (int) $existing->metadata_snapshot['apply_scope'][$key], 409);
            }
            abort_unless(hash_equals($existing->file_checksum, hash_file('sha256', $request->file('file')->getRealPath(), true)), 409);

            return redirect()->route('marks.import.show', $existing);
        }
        $file = $request->file('file');
        unset($data['file']);
        $key = strtolower($data['request_key']);
        unset($data['request_key']);
        $import = $service->upload($request->user()->id, $request->session()->get('staff_auth_version'), $data, $file, $key);

        return redirect()->route('marks.import.show', $import);
    }

    public function show(Request $request, int $import, MarksWorkbook $service)
    {
        $record = $this->authorized($request, $import);
        $previewRows = $record->status === 'Validated' && $record->delete_after > now() ? $service->prepare($record) : null;

        return response()->view('marks.import', compact('record', 'previewRows') + ['preview' => ['school' => SchoolProfile::find(1)?->name ?? 'NATIJA', 'year' => $record->examSubject->examClass->session->label]])->header('Cache-Control', 'no-store, private');
    }

    public function apply(Request $request, int $import, MarksWorkbook $service)
    {
        $this->confirmed($request);
        $record = $this->authorized($request, $import);
        $prepared = $record->status === 'Applied' ? null : $service->prepare($record);
        // The common school lock serializes duplicate confirmation before revision-sensitive draft work.
        DB::transaction(function () use ($request, $record, $service, $prepared): void {
            SchoolProfile::whereKey(1)->lockForUpdate()->firstOrFail();
            $actor = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->auth_version === $request->session()->get('staff_auth_version'), 403);
            $record->refresh();
            Gate::forUser($actor)->authorize('enter', [Mark::class, $record->examSubject, $record->section_label]);
            if ($record->status !== 'Applied') {
                $service->apply($actor->id, $actor->auth_version, $record, $prepared);
            }
        });

        return redirect()->route('marks.import.show', $record)->with('importSaved', 'Import applied once to the draft. No marks were submitted.');
    }

    private function confirmed(Request $request): void
    {
        $request->validate(['confirmed' => ['required', 'accepted']]);
        abort_if(array_diff(array_keys($request->all()), ['_token', 'confirmed', 'reason']), 422);
    }

    public function cancel(Request $request, int $import)
    {
        $this->confirmed($request);
        $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $record = $this->authorized($request, $import);
        DB::transaction(function () use ($request, $record): void {
            SchoolProfile::whereKey(1)->lockForUpdate()->firstOrFail();
            $actor = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->auth_version === $request->session()->get('staff_auth_version'), 403);
            $locked = MarksImport::whereKey($record->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('enter', [Mark::class, $locked->examSubject, $locked->section_label]);
            abort_unless(in_array($locked->status, ['Uploaded', 'Validated'], true), 409, 'Only unapplied imports can be cancelled.');
            $locked->forceFill(['status' => 'Cancelled', 'cancelled_by' => $actor->id, 'cancelled_at' => now(), 'cancel_reason' => $request->input('reason')])->save();
            app(ExaminationMutation::class)->audit($actor, 'marks.import_cancelled', 'MarksImport', $locked->id, []);
        });

        return redirect()->route('marks.import.show', $record);
    }
}
