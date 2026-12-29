@if(!$participant->symbol && $symbolsEditable && $class->roster_confirmed_at && $participant->roster_status==='Included')
<details><summary>Allocate symbol</summary><form method="POST" action="{{ route('admin.examinations.symbols',[$exam,$class]) }}">@csrf
<input type="hidden" name="expected_revision" value="{{ $exam->revision }}"><input type="hidden" name="participant_id" value="{{ $participant->id }}">
<label class="form-label" for="symbol-mode-{{ $participant->id }}">Mode</label><select id="symbol-mode-{{ $participant->id }}" name="mode" class="form-select form-select-sm"><option>Automatic</option><option>Manual</option></select>
<label class="form-label" for="symbol-value-{{ $participant->id }}">Manual symbol (leave blank for Automatic)</label><input id="symbol-value-{{ $participant->id }}" class="form-control form-control-sm" name="symbol" maxlength="30" pattern="[A-Za-z0-9-]{1,30}">
<label class="form-label" for="symbol-reason-{{ $participant->id }}">Reason</label><input id="symbol-reason-{{ $participant->id }}" class="form-control form-control-sm" name="reason" maxlength="500" required>
<p class="small text-secondary">BS year {{ $exam->symbol_bs_year }} locks on first allocation. Allocation is permanent. Automatic numbering continues across years.</p>
<label class="small"><input type="checkbox" name="confirmed" value="1" required> Confirm permanent allocation.</label><button class="btn btn-sm btn-primary">Save Symbol</button></form></details>
@endif
