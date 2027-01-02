    <section class="dashboard-panel exam-overview" aria-labelledby="exam-overview-heading">
        <h2 id="exam-overview-heading" class="panel-heading">Examination details</h2>
        <dl class="exam-metadata">
            <div><dt>Academic session</dt><dd>{{ $exam->session->label }}</dd></div>
            <div><dt>Type</dt><dd>{{ $exam->type_code }}</dd></div>
            <div><dt>Dates (AD)</dt><dd>{{ $exam->starts_on->format('Y-m-d') }} &ndash; {{ $exam->ends_on->format('Y-m-d') }}</dd></div>
            <div><dt>Confirmed BS year</dt><dd>{{ $exam->symbol_bs_year }}</dd></div>
        </dl>
        <h3 class="exam-subheading">Lifecycle</h3>
        <div class="exam-stepper-scroll" tabindex="0" role="region" aria-label="Examination lifecycle">
            <ol class="exam-stepper">
                @foreach (\App\Http\Controllers\ExaminationController::STATUSES as $step)
                    <li @if($exam->status === $step) aria-current="step" @endif>
                        <span class="exam-step-dot" aria-hidden="true"></span>{{ $step }}
                    </li>
                @endforeach
            </ol>
        </div>
        <h3 class="exam-subheading">Configuration summary</h3>
        <dl class="exam-metadata">
            <div><dt>Result system</dt><dd>{{ $exam->result_system }}</dd></div>
            <div><dt>Classes</dt><dd>{{ $classes->total() }}</dd></div>
            <div><dt>Configuration</dt><dd>{{ $editable ? 'Editable' : 'Read-only' }}</dd></div>
        </dl>
        <p class="exam-help">Use the lifecycle controls below for explicit, validated transitions.</p>
    </section>
