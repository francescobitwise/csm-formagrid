@php
    $browser = function (?string $ua): string {
        $ua = trim((string) $ua);
        if ($ua === '') {
            return '—';
        }
        if ($ua === 'manual') {
            return 'Manuale';
        }
        $u = strtolower($ua);
        if (str_contains($u, 'edg/')) return 'Edge';
        if (str_contains($u, 'chrome/')) return 'Chrome';
        if (str_contains($u, 'firefox/')) return 'Firefox';
        if (str_contains($u, 'safari/') && ! str_contains($u, 'chrome/')) return 'Safari';
        return 'Browser';
    };
    $creating = old('_form') === 'create';
    $reopenId = old('_form') === 'update' ? (string) old('_session_id') : '';
    $creatingPlatform = old('_form') === 'platform_create';
    $reopenPlatformId = old('_form') === 'platform_update' ? (string) old('_platform_session_id') : '';
    $fmtPlatform = function (int $sec): string {
        $sec = max(0, $sec);
        $h = intdiv($sec, 3600);
        $m = intdiv($sec % 3600, 60);
        $s = $sec % 60;
        if ($h > 0) {
            return $h.'h '.$m.'m '.$s.'s';
        }
        if ($m > 0) {
            return $m.'m '.$s.'s';
        }

        return $s.'s';
    };
    $canEditEnrollment = auth()->user()?->tenantRoleValue() === \App\Enums\UserRole::Admin->value;
    $enrolledValue = old('enrolled_at', $enrollment->enrolled_at?->timezone('Europe/Rome')->format('Y-m-d\TH:i') ?? '');
    $registeredValue = old('registered_at', $enrollment->user?->created_at?->timezone('Europe/Rome')->format('Y-m-d\TH:i') ?? '');
    $platformTotalSeconds = (int) $platformSessions->sum(fn ($access) => (int) ($access->total_seconds ?? 0));
    $clock = fn (int $seconds): string => \App\Support\CsvDuration::formatClock($seconds);
@endphp

<x-layouts.tenant :title="$course->title.' — Dettaglio tempi'">
    <x-ui.page>
        <x-ui.page-header title="Dettaglio tempi">
            <x-slot:breadcrumb>
                <a href="{{ route('tenant.admin.courses.learners', array_filter(['course' => $course, 'from' => $reportFrom, 'to' => $reportTo])) }}" class="link link-hover">Corsisti</a>
                <span aria-hidden="true">/</span>
                <span class="text-base-content/80">Dettaglio tempi</span>
            </x-slot:breadcrumb>
            <x-slot:subtitle>
                <span class="font-medium text-base-content">{{ $enrollment->user?->name ?? '—' }}</span>
                @if ($enrollment->user?->email)
                    <span class="text-base-content/60">· {{ $enrollment->user->email }}</span>
                @endif
                <span class="mt-1 block leading-snug">{{ $course->title }}</span>
                @if (filled($course->action_code))
                    <span class="mt-1 block font-mono text-xs text-base-content/70">Codice azione {{ $course->action_code }}</span>
                @endif
            </x-slot:subtitle>
            <x-slot:actions>
                @if ($enrollment->user)
                    <x-admin.impersonate-learner :user="$enrollment->user" />
                @endif
            </x-slot:actions>
        </x-ui.page-header>

        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-base-300 px-4 py-4 lg:px-6">
            <div class="space-y-1 text-sm text-base-content/70">
                <p>
                    Iscritto al corso il
                    <strong class="text-base-content">{{ $enrollment->enrolled_at?->timezone('Europe/Rome')->format('d/m/Y H:i') ?? '—' }}</strong>
                </p>
                <p>
                    Iscritto in piattaforma il
                    <strong class="text-base-content">{{ $enrollment->user?->created_at?->timezone('Europe/Rome')->format('d/m/Y H:i') ?? '—' }}</strong>
                </p>
            </div>
            @if ($canEditEnrollment)
                <button type="button" class="btn btn-outline btn-sm" data-modal-open="enrollment-dates-modal">Modifica date</button>
            @endif
        </div>

        <x-admin.report-period-filter :from="$reportFrom" :to="$reportTo">
            <button type="submit"
                    formaction="{{ route('tenant.admin.courses.learners.report.pdf', [$course, $enrollment]) }}"
                    data-no-loader
                    class="btn btn-outline btn-sm inline-flex items-center gap-2">
                <i class="ph ph-file-pdf text-base"></i>
                PDF report
            </button>
        </x-admin.report-period-filter>

        <div class="grid gap-3 border-b border-base-300 px-4 py-5 sm:grid-cols-3 lg:px-6">
            <x-ui.stat title="Sessioni" :value="(int) ($sessionSummary['count'] ?? 0)" />
            <x-ui.stat
                title="Totale tempo visto"
                :value="$fmtPlatform((int) ($sessionSummary['total_seconds'] ?? 0))"
                class="border border-primary/20 bg-primary/5"
            />
            <x-ui.stat title="Permanenza piattaforma" :value="$fmtPlatform($platformTotalSeconds)" />
        </div>

        @include('tenant.admin.courses.partials.learner-time-chart')

        <div class="flex flex-wrap items-start justify-between gap-3 border-b border-base-300 px-4 py-4 lg:px-6">
            <div>
                <h2 class="text-sm font-semibold">Sessioni</h2>
                <p class="mt-1 text-xs text-base-content/60">Ogni riga è un intervallo di visione, in ora italiana. Le sessioni manuali e quelle importate compaiono come «Manuale».</p>
            </div>
            @tenantcan('content.courses.manage')
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="btn btn-primary btn-sm" data-modal-open="create-session-modal">Nuova sessione</button>
                    <button type="button" class="btn btn-outline btn-sm" data-modal-open="import-session-modal">Importa CSV</button>
                </div>
            @endtenantcan
        </div>

        <div class="overflow-x-auto border-b border-base-300">
            <table class="table table-zebra w-full min-w-[760px]">
                <thead>
                    <tr>
                        <th class="whitespace-nowrap">Inizio</th>
                        <th class="whitespace-nowrap">Fine</th>
                        <th>Capitolo</th>
                        <th class="whitespace-nowrap">Origine</th>
                        <th class="whitespace-nowrap">IP</th>
                        <th class="whitespace-nowrap text-right">Video</th>
                        <th class="whitespace-nowrap text-right">SCORM</th>
                        <th class="whitespace-nowrap text-right">Documenti</th>
                        <th class="whitespace-nowrap text-right">Totale</th>
                        @tenantcan('content.courses.manage')
                            <th class="whitespace-nowrap text-right">Azioni</th>
                        @endtenantcan
                    </tr>
                </thead>
                <tbody>
                    @forelse ($sessions as $s)
                        @php
                            $start = \Illuminate\Support\Carbon::parse($s->started_at)->timezone('Europe/Rome');
                            $end = \Illuminate\Support\Carbon::parse($s->ended_at)->timezone('Europe/Rome');
                            $video = (int) ($s->video_seconds ?? 0);
                            $scorm = (int) ($s->scorm_seconds ?? 0);
                            $document = (int) ($s->document_seconds ?? 0);
                            $total = (int) ($s->total_seconds ?? 0);
                            $chapter = (string) ($s->lesson_title ?? '');
                            $editing = $reopenId === (string) $s->id;
                            $storedAgent = trim((string) ($s->user_agent ?? ''));
                            $agentValue = $storedAgent === 'manual' ? '' : $storedAgent;
                        @endphp
                        <tr>
                            <td>
                                <div class="text-sm font-medium whitespace-nowrap">{{ $start->format('d/m/Y H:i:s') }}</div>
                                <div class="text-xs text-base-content/60">{{ $start->locale('it')->isoFormat('dddd') }}</div>
                            </td>
                            <td class="text-sm whitespace-nowrap">{{ $end->format('d/m/Y H:i:s') }}</td>
                            <td class="max-w-xs text-sm">{{ $chapter !== '' ? $chapter : '—' }}</td>
                            <td class="text-sm">{{ $browser($s->user_agent ?? null) }}</td>
                            <td class="text-sm font-mono">{{ $s->ip_address ?? '—' }}</td>
                            <td class="text-right text-sm tabular-nums">{{ $fmtPlatform($video) }}</td>
                            <td class="text-right text-sm tabular-nums">{{ $fmtPlatform($scorm) }}</td>
                            <td class="text-right text-sm tabular-nums">{{ $fmtPlatform($document) }}</td>
                            <td class="text-right text-sm font-semibold tabular-nums">{{ $fmtPlatform($total) }}</td>
                            @tenantcan('content.courses.manage')
                                <td class="text-right">
                                    <div class="flex items-center justify-end gap-2">
                                        <button type="button"
                                                class="btn btn-ghost btn-xs"
                                                onclick="document.getElementById('edit-session-{{ $s->id }}').showModal()">
                                            Modifica
                                        </button>
                                        <form method="post"
                                              action="{{ route('tenant.admin.courses.learners.time.sessions.destroy', [$course, $enrollment, $s->id]) }}"
                                              onsubmit="return confirm('Eliminare questa sessione?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-ghost btn-xs text-error">Elimina</button>
                                        </form>
                                    </div>
                                    <dialog id="edit-session-{{ $s->id }}" class="modal text-left">
                                        <div class="modal-box max-w-lg">
                                            <h3 class="text-base font-semibold">Modifica sessione</h3>
                                            <p class="mt-1 text-xs text-base-content/60">{{ $start->format('d/m/Y H:i:s') }} – {{ $end->format('d/m/Y H:i:s') }}</p>
                                            <form class="mt-4 space-y-3" method="post" action="{{ route('tenant.admin.courses.learners.time.sessions.update', [$course, $enrollment, $s->id]) }}">
                                                @csrf
                                                @method('PUT')
                                                <input type="hidden" name="_form" value="update">
                                                <input type="hidden" name="_session_id" value="{{ $s->id }}">
                                                @include('tenant.admin.courses.partials.session-form-fields', [
                                                    'prefix' => $s->id,
                                                    'lessons' => $lessons,
                                                    'started' => $editing ? old('started_at') : $start->format('Y-m-d\\TH:i:s'),
                                                    'ended' => $editing ? old('ended_at') : $end->format('Y-m-d\\TH:i:s'),
                                                    'videoDuration' => $editing ? old('video_duration') : $clock($video),
                                                    'scormDuration' => $editing ? old('scorm_duration') : $clock($scorm),
                                                    'lessonId' => $editing ? old('lesson_id') : ($s->lesson_id ?? ''),
                                                    'ipAddress' => $editing ? old('ip_address') : ($s->ip_address ?? ''),
                                                    'userAgent' => $editing ? old('user_agent') : $agentValue,
                                                ])
                                                <div class="modal-action mt-2">
                                                    <button type="button" class="btn btn-ghost btn-sm" onclick="this.closest('dialog').close()">Annulla</button>
                                                    <button type="submit" class="btn btn-primary btn-sm">Salva</button>
                                                </div>
                                            </form>
                                        </div>
                                        <form method="dialog" class="modal-backdrop">
                                            <button>Chiudi</button>
                                        </form>
                                    </dialog>
                                </td>
                            @endtenantcan
                        </tr>
                    @empty
                        <tr>
                            <td class="py-12 text-center" colspan="10">
                                <div class="mx-auto max-w-md text-sm text-base-content/70">
                                    <p class="font-medium">Nessuna sessione ancora</p>
                                    <p class="mt-2">
                                        @tenantcan('content.courses.manage')
                                            Aggiungi una sessione, importa un CSV, oppure attendi che il corsista guardi i contenuti del corso.
                                        @else
                                            Il corsista non ha ancora sessioni di visione registrate.
                                        @endtenantcan
                                    </p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($canEditEnrollment && $sessions->isNotEmpty())
                <div class="flex justify-end border-b border-base-300 px-4 py-3 lg:px-6">
                    <form method="post"
                          action="{{ route('tenant.admin.courses.learners.time.sessions.destroy-all', [$course, $enrollment]) }}"
                          onsubmit="return confirm('Eliminare tutte le sessioni di minuti visti di questo corsista su questo corso? Anche quelle fuori dal periodo filtrato. Non si può annullare. Gli accessi alla piattaforma restano.');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-outline btn-sm text-error">Elimina tutto</button>
                    </form>
                </div>
        @endif

        <div class="flex flex-wrap items-start justify-between gap-3 border-b border-base-300 px-4 py-4 lg:px-6">
            <div>
                <h2 class="text-sm font-semibold">Accessi alla piattaforma</h2>
                <p class="mt-2 text-sm text-base-content/80">
                    Totale accesso in piattaforma
                    <strong class="text-base-content">{{ $fmtPlatform($platformTotalSeconds) }}</strong>
                    <span class="text-base-content/60">· {{ $platformSessions->count() }} {{ $platformSessions->count() === 1 ? 'accesso' : 'accessi' }}</span>
                </p>
                <p class="mt-1 text-xs text-base-content/60">Somma delle permanenze, in ora italiana. La permanenza cresce mentre la pagina del corso resta aperta. Gli accessi sono dell’utente e valgono per tutti i suoi corsi.@if (! empty($reportPeriodLabel)) Periodo {{ $reportPeriodLabel }}.@endif</p>
            </div>
            @tenantcan('content.courses.manage')
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="btn btn-primary btn-sm" data-modal-open="create-platform-modal">Nuovo accesso</button>
                    <button type="button" class="btn btn-outline btn-sm" data-modal-open="import-platform-modal">Importa CSV</button>
                </div>
            @endtenantcan
        </div>

        @if ($platformSessions->isEmpty())
            <div class="px-4 py-8 text-center text-sm text-base-content/70 lg:px-6">Nessun accesso registrato.</div>
        @else
            <div class="overflow-x-auto border-b border-base-300">
                <table class="table table-zebra w-full min-w-[640px]">
                    <thead>
                        <tr>
                            <th class="whitespace-nowrap">Ingresso</th>
                            <th class="whitespace-nowrap">Uscita</th>
                            <th class="whitespace-nowrap text-right">Permanenza</th>
                            <th class="whitespace-nowrap">IP</th>
                            @tenantcan('content.courses.manage')
                                <th class="whitespace-nowrap text-right">Azioni</th>
                            @endtenantcan
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($platformSessions as $access)
                            @php
                                $accessStart = \Illuminate\Support\Carbon::parse($access->started_at)->timezone('Europe/Rome');
                                $accessEnd = \Illuminate\Support\Carbon::parse($access->ended_at)->timezone('Europe/Rome');
                                $accessSeconds = (int) ($access->total_seconds ?? 0);
                                $editingPlatform = $reopenPlatformId === (string) $access->id;
                            @endphp
                            <tr>
                                <td class="text-sm whitespace-nowrap">{{ $accessStart->format('d/m/Y H:i:s') }}</td>
                                <td class="text-sm whitespace-nowrap">{{ $accessEnd->format('d/m/Y H:i:s') }}</td>
                                <td class="text-right text-sm tabular-nums">{{ $fmtPlatform($accessSeconds) }}</td>
                                <td class="text-sm font-mono">{{ $access->ip_address ?? '—' }}</td>
                                @tenantcan('content.courses.manage')
                                    <td class="text-right">
                                        <div class="flex items-center justify-end gap-2">
                                            <button type="button"
                                                    class="btn btn-ghost btn-xs"
                                                    onclick="document.getElementById('edit-platform-session-{{ $access->id }}').showModal()">
                                                Modifica
                                            </button>
                                            <form method="post"
                                                  action="{{ route('tenant.admin.courses.learners.time.platform-sessions.destroy', [$course, $enrollment, $access->id]) }}"
                                                  onsubmit="return confirm('Eliminare questo accesso in piattaforma?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-ghost btn-xs text-error">Elimina</button>
                                            </form>
                                        </div>
                                        <dialog id="edit-platform-session-{{ $access->id }}" class="modal text-left">
                                            <div class="modal-box max-w-lg">
                                                <h3 class="text-base font-semibold">Modifica accesso in piattaforma</h3>
                                                <p class="mt-1 text-xs text-base-content/60">{{ $accessStart->format('d/m/Y H:i:s') }} – {{ $accessEnd->format('d/m/Y H:i:s') }}</p>
                                                <form class="mt-4 space-y-3" method="post" action="{{ route('tenant.admin.courses.learners.time.platform-sessions.update', [$course, $enrollment, $access->id]) }}">
                                                    @csrf
                                                    @method('PUT')
                                                    <input type="hidden" name="_form" value="platform_update">
                                                    <input type="hidden" name="_platform_session_id" value="{{ $access->id }}">
                                                    @include('tenant.admin.courses.partials.platform-session-form-fields', [
                                                        'prefix' => 'platform_'.$access->id,
                                                        'started' => $editingPlatform ? old('started_at') : $accessStart->format('Y-m-d\\TH:i:s'),
                                                        'ended' => $editingPlatform ? old('ended_at') : $accessEnd->format('Y-m-d\\TH:i:s'),
                                                        'permanence' => $editingPlatform ? old('permanence') : $clock($accessSeconds),
                                                        'ipAddress' => $editingPlatform ? old('ip_address') : ($access->ip_address ?? ''),
                                                    ])
                                                    <div class="modal-action mt-2">
                                                        <button type="button" class="btn btn-ghost btn-sm" onclick="this.closest('dialog').close()">Annulla</button>
                                                        <button type="submit" class="btn btn-primary btn-sm">Salva</button>
                                                    </div>
                                                </form>
                                            </div>
                                            <form method="dialog" class="modal-backdrop">
                                                <button>Chiudi</button>
                                            </form>
                                        </dialog>
                                    </td>
                                @endtenantcan
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($canEditEnrollment && $platformSessions->isNotEmpty())
            <div class="flex justify-end border-b border-base-300 px-4 py-3 lg:px-6">
                <form method="post"
                      action="{{ route('tenant.admin.courses.learners.time.platform-sessions.destroy-all', [$course, $enrollment]) }}"
                      onsubmit="return confirm('Eliminare tutti gli accessi in piattaforma di questo utente? Anche quelli fuori dal periodo filtrato. Valgono per tutti i suoi corsi. Non si può annullare.');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline btn-sm text-error">Elimina tutti gli accessi</button>
                </form>
            </div>
        @endif

        @tenantcan('content.courses.manage')
            <dialog id="create-session-modal" class="modal text-left" data-ui-modal @if ($creating && $errors->any()) data-open-on-load="1" @endif>
                <div class="modal-box max-w-lg">
                    <h3 class="text-base font-semibold">Nuova sessione</h3>
                    <p class="mt-1 text-xs leading-relaxed text-base-content/60">I minuti si sommano al totale visto. Se indichi la lezione e il tempo copre la sua durata, la percentuale del corso avanza. Senza lezione restano solo i minuti.</p>
                    <form class="mt-4 space-y-3" method="post" action="{{ route('tenant.admin.courses.learners.time.sessions.store', [$course, $enrollment]) }}">
                        @csrf
                        <input type="hidden" name="_form" value="create">
                        @include('tenant.admin.courses.partials.session-form-fields', [
                            'prefix' => 'new',
                            'lessons' => $lessons,
                            'started' => $creating ? old('started_at') : '',
                            'ended' => $creating ? old('ended_at') : '',
                            'videoDuration' => $creating ? old('video_duration', '00:00:00') : '00:00:00',
                            'scormDuration' => $creating ? old('scorm_duration', '00:00:00') : '00:00:00',
                            'lessonId' => $creating ? old('lesson_id') : '',
                            'ipAddress' => $creating ? old('ip_address') : '',
                            'userAgent' => $creating ? old('user_agent') : '',
                        ])
                        <div class="modal-action mt-2">
                            <button type="button" class="btn btn-ghost btn-sm" onclick="this.closest('dialog').close()">Annulla</button>
                            <button type="submit" class="btn btn-primary btn-sm">Aggiungi sessione</button>
                        </div>
                    </form>
                </div>
                <form method="dialog" class="modal-backdrop">
                    <button>Chiudi</button>
                </form>
            </dialog>

            <dialog id="import-session-modal" class="modal text-left" data-ui-modal @if (session('import_errors') || (old('_form') === 'import' && $errors->any())) data-open-on-load="1" @endif>
                <div class="modal-box max-w-lg">
                    <h3 class="text-base font-semibold">Importa sessioni da CSV</h3>
                    <p class="mt-1 text-xs leading-relaxed text-base-content/60">
                        Prima riga di intestazione. Separatore virgola o punto e virgola.
                        Colonne: <span class="font-mono">inizio</span>, <span class="font-mono">fine</span>,
                        <span class="font-mono">minuti_video</span> e/o <span class="font-mono">minuti_scorm</span>,
                        <span class="font-mono">lezione</span> (facoltativa, titolo esatto),
                        <span class="font-mono">ip</span> e <span class="font-mono">user_agent</span> (facoltativi).
                        Durata in <span class="font-mono">hh:mm:ss</span>, ad esempio <span class="font-mono">01:07:14</span>.
                        Date nel formato <span class="font-mono">gg/mm/aaaa hh:mm</span>.
                        Senza la spunta, l’import aggiunge sessioni.
                    </p>
                    <a href="{{ route('tenant.admin.courses.learners.time.sessions.template', [$course, $enrollment]) }}"
                       data-no-loader
                       class="mt-3 inline-block link link-primary text-xs font-semibold">
                        Scarica il modello CSV
                    </a>
                    <form class="mt-4 space-y-3" method="post" enctype="multipart/form-data" action="{{ route('tenant.admin.courses.learners.time.sessions.import', [$course, $enrollment]) }}"
                          onsubmit="return !this.replace_existing?.checked || confirm('Sostituire tutte le sessioni di questo corsista su questo corso con quelle del CSV? Anche quelle fuori dal periodo filtrato. Non si può annullare.');">
                        @csrf
                        <input type="hidden" name="_form" value="import">
                        <input id="csv_file" name="csv_file" type="file" accept=".csv,.txt,text/csv" required class="file-input file-input-bordered file-input-sm w-full">
                        @if ($canEditEnrollment)
                            <label class="flex items-start gap-2 text-xs text-base-content/80">
                                <input type="checkbox" name="replace_existing" value="1" class="checkbox checkbox-sm mt-0.5" @checked(old('_form') === 'import' && old('replace_existing'))>
                                <span>Sostituisci le sessioni già presenti. Verranno eliminate prima di importare il file.</span>
                            </label>
                        @endif
                        <div class="modal-action mt-2">
                            <button type="button" class="btn btn-ghost btn-sm" onclick="this.closest('dialog').close()">Annulla</button>
                            <button type="submit" class="btn btn-primary btn-sm">Importa CSV</button>
                        </div>
                    </form>
                    @if (session('import_errors'))
                        <div class="mt-4 border border-warning/40 bg-warning/10 p-3 text-xs">
                            <p class="font-semibold">Righe non importate</p>
                            <ul class="mt-2 list-inside list-disc space-y-1">
                                @foreach (session('import_errors') as $importError)
                                    <li>{{ $importError }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </div>
                <form method="dialog" class="modal-backdrop">
                    <button>Chiudi</button>
                </form>
            </dialog>

            <dialog id="create-platform-modal" class="modal text-left" data-ui-modal @if ($creatingPlatform && $errors->any()) data-open-on-load="1" @endif>
                <div class="modal-box max-w-lg">
                    <h3 class="text-base font-semibold">Nuovo accesso in piattaforma</h3>
                    <p class="mt-1 text-xs leading-relaxed text-base-content/60">Inserisci ingresso, uscita e permanenza in ora italiana. La permanenza può essere più corta dell’intervallo tra ingresso e uscita.</p>
                    <form class="mt-4 space-y-3" method="post" action="{{ route('tenant.admin.courses.learners.time.platform-sessions.store', [$course, $enrollment]) }}">
                        @csrf
                        <input type="hidden" name="_form" value="platform_create">
                        @include('tenant.admin.courses.partials.platform-session-form-fields', [
                            'prefix' => 'platform_new',
                            'started' => $creatingPlatform ? old('started_at') : '',
                            'ended' => $creatingPlatform ? old('ended_at') : '',
                            'permanence' => $creatingPlatform ? old('permanence', '00:00:00') : '00:00:00',
                            'ipAddress' => $creatingPlatform ? old('ip_address') : '',
                        ])
                        <div class="modal-action mt-2">
                            <button type="button" class="btn btn-ghost btn-sm" onclick="this.closest('dialog').close()">Annulla</button>
                            <button type="submit" class="btn btn-primary btn-sm">Aggiungi accesso</button>
                        </div>
                    </form>
                </div>
                <form method="dialog" class="modal-backdrop">
                    <button>Chiudi</button>
                </form>
            </dialog>

            <dialog id="import-platform-modal" class="modal text-left" data-ui-modal @if (session('platform_import_errors') || (old('_form') === 'platform_import' && $errors->any())) data-open-on-load="1" @endif>
                <div class="modal-box max-w-lg">
                    <h3 class="text-base font-semibold">Importa accessi da CSV</h3>
                    <p class="mt-1 text-xs leading-relaxed text-base-content/60">
                        Prima riga di intestazione. Separatore virgola o punto e virgola.
                        Colonne: <span class="font-mono">ingresso</span>, <span class="font-mono">uscita</span>,
                        <span class="font-mono">permanenza</span> in un solo valore <span class="font-mono">hh:mm:ss</span>,
                        ad esempio <span class="font-mono">02:54:37</span>.
                        <span class="font-mono">ip</span> e <span class="font-mono">user_agent</span> sono facoltativi.
                        Senza la spunta, l’import aggiunge accessi.
                    </p>
                    <a href="{{ route('tenant.admin.courses.learners.time.platform-sessions.template', [$course, $enrollment]) }}"
                       data-no-loader
                       class="mt-3 inline-block link link-primary text-xs font-semibold">
                        Scarica il modello CSV
                    </a>
                    <form class="mt-4 space-y-3" method="post" enctype="multipart/form-data" action="{{ route('tenant.admin.courses.learners.time.platform-sessions.import', [$course, $enrollment]) }}"
                          onsubmit="return !this.replace_existing?.checked || confirm('Sostituire tutti gli accessi in piattaforma di questo utente con quelli del CSV? Anche quelli fuori dal periodo filtrato. Valgono per tutti i suoi corsi. Non si può annullare.');">
                        @csrf
                        <input type="hidden" name="_form" value="platform_import">
                        <input id="platform_csv_file" name="csv_file" type="file" accept=".csv,.txt,text/csv" required class="file-input file-input-bordered file-input-sm w-full">
                        @if ($canEditEnrollment)
                            <label class="flex items-start gap-2 text-xs text-base-content/80">
                                <input type="checkbox" name="replace_existing" value="1" class="checkbox checkbox-sm mt-0.5" @checked(old('_form') === 'platform_import' && old('replace_existing'))>
                                <span>Sostituisci gli accessi già presenti. Verranno eliminati prima di importare il file.</span>
                            </label>
                        @endif
                        <div class="modal-action mt-2">
                            <button type="button" class="btn btn-ghost btn-sm" onclick="this.closest('dialog').close()">Annulla</button>
                            <button type="submit" class="btn btn-primary btn-sm">Importa CSV</button>
                        </div>
                    </form>
                    @if (session('platform_import_errors'))
                        <div class="mt-4 border border-warning/40 bg-warning/10 p-3 text-xs">
                            <p class="font-semibold">Righe non importate</p>
                            <ul class="mt-2 list-inside list-disc space-y-1">
                                @foreach (session('platform_import_errors') as $importError)
                                    <li>{{ $importError }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </div>
                <form method="dialog" class="modal-backdrop">
                    <button>Chiudi</button>
                </form>
            </dialog>
        @endtenantcan

        @if ($canEditEnrollment)
            <dialog id="enrollment-dates-modal" class="modal text-left" data-ui-modal @if ($errors->has('enrolled_at') || $errors->has('registered_at')) data-open-on-load="1" @endif>
                <div class="modal-box max-w-lg">
                    <h3 class="text-base font-semibold">Date di iscrizione</h3>
                    <p class="mt-1 text-xs leading-relaxed text-base-content/60">Ora italiana. Le date compaiono nel PDF.</p>
                    <form class="mt-4 space-y-3" method="post" action="{{ route('tenant.admin.courses.learners.enrolled-at.update', [$course, $enrollment]) }}">
                        @csrf
                        @method('PUT')
                        <label class="form-control w-full">
                            <span class="label-text text-xs font-semibold">Iscritto al corso il</span>
                            <input type="datetime-local" name="enrolled_at" value="{{ $enrolledValue }}" required class="input input-bordered input-sm w-full">
                        </label>
                        @error('enrolled_at')
                            <p class="text-xs text-error">{{ $message }}</p>
                        @enderror
                        <div class="modal-action mt-2">
                            <button type="button" class="btn btn-ghost btn-sm" onclick="this.closest('dialog').close()">Annulla</button>
                            <button type="submit" class="btn btn-primary btn-sm">Salva data corso</button>
                        </div>
                    </form>
                    @if ($enrollment->user)
                        <form class="mt-4 space-y-3 border-t border-base-300 pt-4" method="post" action="{{ route('tenant.admin.courses.learners.registered-at.update', [$course, $enrollment]) }}">
                            @csrf
                            @method('PUT')
                            <label class="form-control w-full">
                                <span class="label-text text-xs font-semibold">Iscritto in piattaforma il</span>
                                <input type="datetime-local" name="registered_at" value="{{ $registeredValue }}" required class="input input-bordered input-sm w-full">
                            </label>
                            @error('registered_at')
                                <p class="text-xs text-error">{{ $message }}</p>
                            @enderror
                            <div class="modal-action mt-2">
                                <button type="submit" class="btn btn-outline btn-sm">Salva data piattaforma</button>
                            </div>
                        </form>
                    @endif
                </div>
                <form method="dialog" class="modal-backdrop">
                    <button>Chiudi</button>
                </form>
            </dialog>
        @endif

        @if ($errors->any() && $reopenId !== '' && $sessions->contains(fn ($s) => (string) $s->id === $reopenId))
            <script>
                document.getElementById(@json('edit-session-'.$reopenId))?.showModal();
            </script>
        @endif
        @if ($errors->any() && $reopenPlatformId !== '' && $platformSessions->contains(fn ($access) => (string) $access->id === $reopenPlatformId))
            <script>
                document.getElementById(@json('edit-platform-session-'.$reopenPlatformId))?.showModal();
            </script>
        @endif
    </x-ui.page>
</x-layouts.tenant>
