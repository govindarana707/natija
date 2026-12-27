@if($symbolsEditable && $class->roster_confirmed_at && $participant->roster_status==='Included')
<details><summary>{{ $participant->currentSymbol?'Correct':'Allocate' }} symbol</summary><form method="POST" action="{{ route('admin.examinations.symbols',[$exam,$class]) }}">@csrf
<input type="hidden" name="expected_revision" value="{{ $exam->revision }}"><input type="hidden" name="participant_id" value="{{ $participant->id }}"><input type="hidden" name="current_symbol_id" value="{{ $participant->currentSymbol?->id??0 }}">
<label class="form-label" for="symbol-mode-{{ $participant->id }}">Mode</label><select id="symbol-mode-{{ $participant->id }}" name="mode" class="form-select form-select-sm"><option>Automatic</option><option>Manual</option></select>
<label class="form-label" for="symbol-value-{{ $participant->id }}">Manual symbol (leave blank for Automatic)</label><input id="symbol-value-{{ $participant->id }}" class="form-control form-control-sm" name="symbol" maxlength="30" pattern="[A-Za-z0-9-]{1,30}">
<label class="form-label" for="symbol-reason-{{ $participant->id }}">Reason</label><input id="symbol-reason-{{ $participant->id }}" class="form-control form-control-sm" name="reason" maxlength="500" required>
<p class="small text-secondary">BS year {{ $exam->symbol_bs_year }} locks on first allocation. Corrections permanently retire the old symbol. Processed/published history requires a separate controlled workflow.</p>
<label class="small"><input type="checkbox" name="confirmed" value="1" required> Confirm allocation/correction.</label><button class="btn btn-sm btn-primary">Save Symbol</button></form></details>
@endif
