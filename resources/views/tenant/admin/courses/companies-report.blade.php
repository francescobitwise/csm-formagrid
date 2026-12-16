<x-layouts.tenant :title="'Report aziende — '.$course->title">
    <x-ui.page>
        <x-ui.page-header title="Report aziende">
            <x-slot:breadcrumb>
                <a href="{{ route('tenant.admin.courses.learners', array_filter(['course' => $course, 'from' => $reportFrom, 'to' => $reportTo])) }}" class="link link-hover">Report corsisti</a>
                <span aria-hidden="true">/</span>
                <span class="text-base-content/80">Aziende</span>
            </x-slot:breadcrumb>
            <x-slot:subtitle>
                <p>Corso: {{ $course->title }}</p>
                <p class="mt-1 text-sm text-base-content/65">
                    {{ auth()->user()?->isCompanyManager() ? 'Ore della tua azienda' : 'Totale ore (tutte le aziende)' }}: <strong class="text-base-content">{{ number_format(($totalSecondsAll ?? 0) / 3600, 2, ',', '.') }}</strong>
                    @if (! empty($reportPeriodLabel))
                        <span> · Periodo {{ $reportPeriodLabel }}</span>
                    @endif
                </p>
            </x-slot:subtitle>
        </x-ui.page-header>

        <x-admin.report-period-filter :from="$reportFrom" :to="$reportTo">
            <button type="submit"
                    formaction="{{ route('tenant.admin.courses.companies-report.csv', $course) }}"
                    class="btn btn-outline btn-sm inline-flex items-center gap-2">
                <i class="ph ph-file-csv text-base"></i>
                Esporta CSV
            </button>
        </x-admin.report-period-filter>

        <div class="overflow-x-auto border-b border-base-300">
            <table class="table table-zebra w-full text-sm">
                <thead>
                    <tr>
                        <th>Azienda</th>
                        <th>Corsisti</th>
                        <th>Iscrizioni completate</th>
                        <th class="text-right">Ore totali</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $r)
                        @php
                            $name = $r->company_name ?: 'Senza azienda';
                            $seconds = (int) ($r->total_seconds ?? 0);
                        @endphp
                        <tr>
                            <td class="font-medium">{{ $name }}</td>
                            <td class="text-base-content/70">{{ (int) ($r->learners_count ?? 0) }}</td>
                            <td class="text-base-content/70">{{ (int) ($r->completed_enrollments ?? 0) }}</td>
                            <td class="text-right font-semibold">
                                {{ number_format($seconds / 3600, 2, ',', '.') }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="py-10 text-center text-base-content/60">Nessun dato. Il corso non ha ancora iscrizioni.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.page>
</x-layouts.tenant>
