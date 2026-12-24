@php
    $timeChart = \App\Support\LearnerTimeChart::from($sessions, $platformSessions);
@endphp

@if ($timeChart['days'] !== [])
    <div class="border-b border-base-300 px-4 py-5 lg:px-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h2 class="text-sm font-semibold">Confronto tempi</h2>
                <p class="mt-1 text-xs leading-relaxed text-base-content/60">
                    Per ogni giorno: tempo visto nelle sessioni e permanenza in piattaforma, in ora italiana.
                </p>
            </div>
            <div class="flex flex-wrap gap-4 text-xs tabular-nums text-base-content/70">
                <span>Sessioni <strong class="text-base-content">{{ \App\Support\LearnerTimeChart::formatSeconds($timeChart['session_seconds']) }}</strong></span>
                <span>Piattaforma <strong class="text-base-content">{{ \App\Support\LearnerTimeChart::formatSeconds($timeChart['platform_seconds']) }}</strong></span>
            </div>
        </div>

        <div class="relative mt-4 h-72 w-full">
            <canvas id="learner-time-chart" aria-label="Grafico giornaliero di sessioni e permanenza in piattaforma"></canvas>
        </div>
        <script type="application/json" id="learner-time-chart-data">@json($timeChart)</script>
    </div>
@endif
