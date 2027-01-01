<?php

namespace App\Http\Controllers;

use App\Models\Mark;
use App\Models\SchoolProfile;
use App\Services\Results\PublishedCorrection;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PublishedCorrectionController extends Controller
{
    public function __construct(private PublishedCorrection $service) {}

    private function page(Request $request, Mark $mark, array $review = [])
    {
        $class = $mark->examClass;
        $this->service->authorize($request->user(), $class);

        return response()->view('admin.published-correction', $review + [
            'mark' => $mark, 'class' => $class, 'subject' => $mark->examSubject,
            'preview' => ['school' => SchoolProfile::findOrFail(1)->name, 'year' => $class->session->label],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function edit(Request $request, Mark $mark)
    {
        return $this->page($request, $mark);
    }

    public function preview(Request $request, Mark $mark)
    {
        $input = $request->validate([
            'reason' => 'required|string|max:1000', 'exam_revision' => 'required|integer|min:1',
            'mark_revision' => 'required|integer|min:1', 'class_revision' => 'required|integer|min:1',
            'theory_mark' => 'nullable|string|max:10', 'practical_mark' => 'nullable|string|max:10',
            'theory_absent' => 'sometimes|boolean', 'practical_absent' => 'sometimes|boolean',
        ]);
        $review = $this->service->preview($request->user(), $mark, $input);
        $token = (string) Str::uuid();
        $request->session()->put('publication_preview', ['token' => $token] + $review['ticket']);

        return $this->page($request, $mark, $review + compact('token'));
    }

    public function confirm(Request $request, Mark $mark)
    {
        $confirmation = $request->validate(['token' => 'required|uuid', 'confirmed' => 'accepted',
            'backup_reference' => 'required|string|max:100', 'backup_confirmed' => 'accepted']);
        $ticket = $request->session()->get('publication_preview');
        abort_unless($ticket && hash_equals($ticket['token'], $confirmation['token']), 409, 'Preview again before confirming.');
        $this->service->confirm($request->user(), $mark, $ticket, $confirmation);
        $request->session()->forget('publication_preview');

        return redirect()->route('admin.marks-entry', ['exam_id' => $mark->examClass->exam_id,
            'exam_subject_id' => $mark->exam_subject_id, 'section_label' => $mark->section_label])
            ->with('marksSaved', 'Marks corrected and the class republished. Previous result grants expired.');
    }
}
