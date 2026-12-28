@if($editable)
<details class="mt-3"><summary>Excel Import / Export Sample</summary>
<p class="small text-secondary">XLSX only, up to 5,000,000 bytes and 1000 students. Keep IDs, names and the hidden template metadata intact. Blank cells preserve existing values; zero updates zero. Use native Excel TRUE/FALSE for absence. Upload previews never submit marks.</p>
<form method="POST" action="{{ route($teacher?'teacher.marks.xlsx.template':'admin.marks.xlsx.template') }}" class="mb-2">@csrf @foreach($scope as $key=>$value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach<button class="btn btn-sm btn-outline-primary">Export Sample</button></form>
<form method="POST" enctype="multipart/form-data" action="{{ route($teacher?'teacher.marks.xlsx.upload':'admin.marks.xlsx.upload') }}">@csrf @foreach($scope as $key=>$value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach<input type="hidden" name="request_key" value="{{ (string)Illuminate\Support\Str::uuid() }}"><label class="form-label" for="marks-xlsx">Import Marks</label><input id="marks-xlsx" type="file" name="file" accept=".xlsx" class="form-control form-control-sm" required><button class="btn btn-sm btn-primary mt-2">Upload and Validate</button></form>
</details>
@endif
