@props(['completed', 'total', 'percentage', 'examination'])
<div class="marks-progress">
    <span>{{ $completed }}/{{ $total }} ({{ $percentage }}%)</span>
    <progress max="100" value="{{ $percentage }}" aria-label="{{ $examination }}: {{ $completed }} of {{ $total }} subjects entered">{{ $percentage }}%</progress>
</div>
