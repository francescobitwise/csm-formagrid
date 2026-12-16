<x-layouts.tenant :title="$course->title.' — Corsisti'">
    <x-ui.page>
        <x-ui.page-header :title="$course->title">
            <x-slot:breadcrumb>
                <a href="{{ route('tenant.admin.courses.index') }}" class="link link-hover">Corsi</a>
                <span aria-hidden="true">/</span>
                <span class="text-base-content/80">Corsisti</span>
            </x-slot:breadcrumb>
            <x-slot:subtitle>
                <span class="mt-1 block break-all font-mono text-xs text-base-content/50">{{ $course->slug }}</span>
                <p class="mt-2 max-w-3xl text-sm leading-relaxed text-base-content/70">
                    Minuti visti: somma delle sessioni di video, SCORM e documenti. Completamento: progressi sulle lezioni.
                    «Sta guardando» indica attività (video o SCORM) negli ultimi {{ (int) $activeWithinSeconds }} secondi.
                    @tenantcan('content.courses.manage')
                        Dal dettaglio di ogni corsista puoi aggiungere, modificare, eliminare e importare le sessioni.
                    @else
                        Consultazione in sola lettura.
                    @endtenantcan
                </p>
            </x-slot:subtitle>
            <x-slot:actions>
                <a href="{{ route('tenant.admin.courses.companies-report', array_filter(['course' => $course, 'from' => $reportFrom, 'to' => $reportTo])) }}"
                   class="btn btn-outline btn-sm inline-flex items-center gap-2">
                    <i class="ph ph-buildings text-base"></i>
                    Report aziende
                </a>
                @php($v = (string) ($course->status?->value ?? $course->status))
                <span @class([
                    'badge',
                    'badge-success' => $v === 'published',
                    'badge-warning' => $v === 'draft',
                    'badge-ghost' => ! in_array($v, ['published', 'draft'], true),
                ])>
                    {{ \App\Enums\CourseStatus::tryFrom($v)?->label() ?? $v }}
                </span>
            </x-slot:actions>
        </x-ui.page-header>

        <x-admin.report-period-filter :from="$reportFrom" :to="$reportTo">
            <button type="submit"
                    formaction="{{ route('tenant.admin.courses.learners.pdf', $course) }}"
                    data-no-loader
                    class="btn btn-outline btn-sm inline-flex items-center gap-2">
                <i class="ph ph-file-pdf text-base"></i>
                Esporta PDF ore corso
            </button>
        </x-admin.report-period-filter>

        <div class="overflow-x-auto border-b border-base-300">
            <table class="table table-zebra w-full">
                <thead>
                    <tr>
                        <th>Corsista</th>
                        <th>Minuti visti</th>
                        <th>Completamento</th>
                        <th>Stato</th>
                        <th class="text-right">Ultima attività</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($enrollments as $enrollment)
                        <tr>
                            <td>
                                <div class="text-sm font-medium">{{ $enrollment->user?->name ?? '—' }}</div>
                                <div class="mt-1 text-xs text-base-content/60">{{ $enrollment->user?->email ?? '' }}</div>
                                <div class="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1">
                                    <a class="link link-primary text-xs"
                                       href="{{ route('tenant.admin.courses.learners.time', array_filter(['course' => $course, 'enrollment' => $enrollment, 'from' => $reportFrom, 'to' => $reportTo])) }}">
                                        Dettaglio tempi &rarr;
                                    </a>
                                    <span class="text-base-content/50">·</span>
                                    <a class="link link-hover text-xs"
                                       data-no-loader
                                       href="{{ route('tenant.admin.courses.learners.report.pdf', array_filter(['course' => $course, 'enrollment' => $enrollment, 'from' => $reportFrom, 'to' => $reportTo])) }}">
                                        PDF report &rarr;
                                    </a>
                                    @if ($enrollment->user)
                                        <x-admin.impersonate-learner :user="$enrollment->user" />
                                    @endif
                                </div>
                                @if ($enrollment->is_watching_now)
                                    <div class="mt-2">
                                        <span class="badge badge-success gap-1">
                                            <span class="inline-block h-1.5 w-1.5 rounded-full bg-success"></span>
                                            Sta guardando
                                        </span>
                                    </div>
                                @endif
                            </td>
                            <td>
                                <div class="text-sm">{{ (int) ($enrollment->minutes_watched ?? 0) }}</div>
                                <div class="mt-1 text-xs text-base-content/60">min</div>
                            </td>
                            <td>
                                @php($pct = (float) ($enrollment->progress_pct ?? 0))
                                @php($pctClamped = (int) min(100, max(0, $pct)))
                                <div class="flex items-center gap-3">
                                    <progress class="progress progress-primary w-40" value="{{ $pctClamped }}" max="100"></progress>
                                    <div class="text-sm">{{ number_format($pct, 0) }}%</div>
                                </div>
                            </td>
                            <td>
                                @php($s = (string) ($enrollment->status?->value ?? $enrollment->status))
                                <span @class([
                                    'badge',
                                    'badge-success' => $s === 'completed',
                                    'badge-info' => $s === 'active',
                                    'badge-ghost' => ! in_array($s, ['completed', 'active'], true),
                                ])>
                                    {{ $s }}
                                </span>
                            </td>
                            <td class="text-right">
                                @if ($enrollment->last_activity_at)
                                    <div class="text-sm">{{ $enrollment->last_activity_at->format('d/m/Y H:i') }}</div>
                                    <div class="mt-1 text-xs text-base-content/60">{{ $enrollment->last_activity_at->diffForHumans() }}</div>
                                @else
                                    <div class="text-sm text-base-content/60">—</div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td class="py-10 text-base-content/70" colspan="5">
                                Nessun corsista iscritto a questo corso.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="px-4 py-4 lg:px-6">
            {{ $enrollments->links() }}
        </div>
    </x-ui.page>
</x-layouts.tenant>
