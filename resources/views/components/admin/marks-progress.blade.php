@props(['completed', 'total', 'percentage', 'examination', 'unit' => 'subjects entered'])
<div class="marks-progress">
    <span>{{ $completed }}/{{ $total }} ({{ $percentage }}%)</span>
    <progress max="100" value="{{ $percentage }}" aria-label="{{ $examination }}: {{ $completed }} of {{ $total }} {{ $unit }}">{{ $percentage }}%</progress>
</div>
