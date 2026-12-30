<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\ExamSubject;
use App\Models\Mark;
use App\Models\SchoolProfile;
use App\Models\User;
use App\Services\Spreadsheets\MarksWorkbook;
use App\Support\SectionLabel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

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

    private function authorized(Request $request, string $id, bool $optional = false): ?object
    {
        $this->guard();
        $receipt = AuditEvent::where('correlation_id', $id)->whereIn('action', ['marks.import_applied', 'marks.import_cancelled'])->first();
        if ($receipt) {
            $data = $receipt->after_data;
            $record = (object) [
                'id' => $id, 'requested_by' => $receipt->actor_id, 'auth_version' => $data['auth_version'],
                'session_hash' => $data['session_hash'], 'exam_subject_id' => $receipt->entity_id,
                'section_label' => $data['scope']['section_label'], 'metadata_snapshot' => ['apply_scope' => $data['scope']],
                'file_checksum' => $data['checksum'], 'row_count' => $data['row_count'], 'private_path' => null,
                'status' => $receipt->action === 'marks.import_applied' ? 'Applied' : 'Cancelled',
                'source_name' => 'Marks workbook', 'outcome' => [],
            ];
        } else {
            $record = $request->session()->get('marks_preview');
            if (! $record || $record->id !== $id) {
                abort_unless($optional, 403);

                return null;
            }
            // Authorization and rendering must not attach live Eloquent relations to the stored preview.
            $record = clone $record;
            if ($record->delete_after <= now()) {
                $this->discard($request, $record);
                abort(409, 'Preview expired. Upload a fresh template.');
            }
        }
        abort_unless($record->requested_by === $request->user()->id
            && $record->auth_version === $request->session()->get('staff_auth_version')
            && hash_equals($record->session_hash, hash('sha256', $request->session()->getId())), 403);
        $record->examSubject = ExamSubject::findOrFail($record->exam_subject_id);
        Gate::authorize('enter', [Mark::class, $record->examSubject, $record->section_label]);

        return $record;
    }

    private function discard(Request $request, object $record): void
    {
        if ($record->private_path) {
            Storage::disk('local')->delete($record->private_path);
        }
        if ($request->session()->get('marks_preview')?->id === $record->id) {
            $request->session()->forget('marks_preview');
        }
    }

    public function upload(Request $request, MarksWorkbook $service)
    {
        $data = $this->scope($request, true);
        $existing = $this->authorized($request, strtolower($data['request_key']), true);
        if ($existing) {
            foreach ($existing->metadata_snapshot['apply_scope'] as $key => $value) {
                $matches = $key === 'section_label'
                    ? (string) $data[$key] === (string) $value
                    : (int) $data[$key] === (int) $value;
                abort_unless($matches, 409, 'Request scope changed.');
            }
            abort_unless(hash_equals($existing->file_checksum, hash_file('sha256', $request->file('file')->getRealPath())), 409);

            abort_if($existing->status === 'Cancelled', 409);

            return redirect()->route('marks.import.show', $existing->id);
        }
        $file = $request->file('file');
        unset($data['file']);
        $key = strtolower($data['request_key']);
        unset($data['request_key']);
        $import = $service->upload($request->user()->id, $request->session()->get('staff_auth_version'), $data, $file, $key);

        if ($previous = $request->session()->get('marks_preview')) {
            $this->discard($request, $previous);
        }
        $request->session()->put('marks_preview', $import);

        return redirect()->route('marks.import.show', $import->id);
    }

    public function show(Request $request, string $import, MarksWorkbook $service)
    {
        $record = $this->authorized($request, $import);
        $previewRows = $record->status === 'Validated' && $record->delete_after > now() ? $service->prepare($record) : null;

        return response()->view('marks.import', compact('record', 'previewRows') + ['preview' => ['school' => SchoolProfile::find(1)?->name ?? 'NATIJA', 'year' => $record->examSubject->examClass->session->label]])->header('Cache-Control', 'no-store, private');
    }

    public function apply(Request $request, string $import, MarksWorkbook $service)
    {
        $this->confirmed($request);
        $record = $this->authorized($request, $import);
        abort_unless(in_array($record->status, ['Applied', 'Validated'], true), 409);
        $prepared = $record->status === 'Applied' ? null : $service->prepare($record);
        // The common school lock serializes duplicate confirmation before revision-sensitive draft work.
        DB::transaction(function () use ($request, $record, $service, $prepared): void {
            SchoolProfile::whereKey(1)->lockForUpdate()->firstOrFail();
            $actor = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->auth_version === $request->session()->get('staff_auth_version'), 403);
            $current = $this->authorized($request, $record->id);
            Gate::forUser($actor)->authorize('enter', [Mark::class, $current->examSubject, $current->section_label]);
            if ($current->status !== 'Applied') {
                $service->apply($actor->id, $actor->auth_version, $current, $prepared);
            }
        });
        $this->discard($request, $record);

        return redirect()->route('marks.import.show', $record->id)->with('importSaved', 'Import applied once to the draft. No marks were submitted.');
    }

    private function confirmed(Request $request): void
    {
        $request->validate(['confirmed' => ['required', 'accepted']]);
        abort_if(array_diff(array_keys($request->all()), ['_token', 'confirmed', 'reason']), 422);
    }

    public function cancel(Request $request, string $import)
    {
        $this->confirmed($request);
        $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $record = $this->authorized($request, $import);
        DB::transaction(function () use ($request, $record): void {
            SchoolProfile::whereKey(1)->lockForUpdate()->firstOrFail();
            $actor = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->auth_version === $request->session()->get('staff_auth_version'), 403);
            $current = $this->authorized($request, $record->id);
            Gate::forUser($actor)->authorize('enter', [Mark::class, $current->examSubject, $current->section_label]);
            abort_unless(in_array($current->status, ['Validated', 'Rejected'], true), 409);
            app(MarksWorkbook::class)->record($actor, $current, 'cancelled');
        });
        $this->discard($request, $record);

        return redirect()->route('marks.import.show', $record->id);
    }
}
