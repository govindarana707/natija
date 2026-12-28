@props(['href'=>null])
@if($href)
<a href="{{ $href }}" {{ $attributes->class(['btn btn-sm btn-primary ms-auto d-inline-flex align-items-center gap-1']) }} aria-label="Download PDF">
<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 3v12m-5-5 5 5 5-5M4 16v5h16v-5" /></svg>Download PDF
</a>
@else
<button type="button" {{ $attributes->class(['btn btn-sm btn-primary ms-auto d-inline-flex align-items-center gap-1']) }} aria-label="Download PDF (preview only; generation pending)" title="Preview only — actual PDF generation is pending">
    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 3v12m-5-5 5 5 5-5M4 16v5h16v-5" /></svg>
    Download PDF <span class="small">(Preview)</span>
</button>

@endif
