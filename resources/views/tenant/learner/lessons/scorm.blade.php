<x-layouts.tenant :title="$lesson->title">
    <x-lesson-player-layout
        :course="$course"
        :lesson="$lesson"
        :enrollment="$enrollment"
        :completedLessonIds="$completedLessonIds"
        :accessibleLessonIds="$accessibleLessonIds"
        :completedCount="$completedCount"
        :totalCount="$totalCount"
        :lessonProgressPct="$lessonProgressPct"
    >
        @if ($lesson->scormPackage)
            @php
                $launchPath = (string) (data_get($lesson->scormPackage->manifest, 'launch_path') ?: 'index.html');
                $slideW = (int) (data_get($lesson->scormPackage->manifest, 'slide_width') ?: 16);
                $slideH = (int) (data_get($lesson->scormPackage->manifest, 'slide_height') ?: 9);
                if ($slideW < 1 || $slideH < 1) {
                    $slideW = 16;
                    $slideH = 9;
                }
            @endphp
            <div class="learner-stage-frame learner-stage-frame--scorm">
                @include('tenant.learner.lessons.partials.content-head', [
                    'course' => $course,
                    'lesson' => $lesson,
                    'showLessonNav' => false,
                ])
                @if ($enrollment->status === \App\Enums\EnrollmentStatus::Completed && empty($nextLessonId))
                    <div class="px-4 pt-3">
                        <x-ui.alert type="success">
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <p class="font-medium">Hai completato il corso.</p>
                                <div class="flex flex-wrap items-center gap-2">
                                    <a href="{{ route('tenant.courses.certificate', $course) }}" class="btn btn-sm btn-outline gap-2">
                                        <i class="ph ph-certificate" aria-hidden="true"></i>
                                        Scarica certificato
                                    </a>
                                    <a href="{{ route('tenant.courses.show', $course) }}" class="btn btn-sm btn-ghost">Torna al corso</a>
                                </div>
                            </div>
                        </x-ui.alert>
                    </div>
                @endif
                <div
                    class="learner-scorm-shell"
                    style="--scorm-ar-w: {{ $slideW }}; --scorm-ar-h: {{ $slideH }};"
                >
                    <iframe
                        id="scorm-frame"
                        title="{{ $lesson->title }}"
                        src="{{ route('tenant.scorm.asset', ['package' => $lesson->scormPackage->id, 'path' => $launchPath]) }}"
                        data-package-id="{{ $lesson->scormPackage->id }}"
                        data-enrollment-id="{{ $enrollment->id }}"
                        data-csrf-token="{{ csrf_token() }}"
                        class="learner-scorm-frame"
                        allow="autoplay; fullscreen; unload; encrypted-media; picture-in-picture"
                        allowfullscreen
                    ></iframe>
                </div>
            </div>
            <script type="application/json" id="scorm-initial-cmi">@json($scormInitialCmi ?? null)</script>
            <script>
                const scormFrame = document.getElementById('scorm-frame');
                const initialCmi = (() => {
                    try {
                        return JSON.parse(document.getElementById('scorm-initial-cmi')?.textContent || 'null');
                    } catch (_) {
                        return null;
                    }
                })();
                globalThis.initScormRuntime?.({
                    packageId: scormFrame?.dataset?.packageId || '',
                    enrollmentId: scormFrame?.dataset?.enrollmentId || '',
                    csrfToken: scormFrame?.dataset?.csrfToken || '',
                    initialCmi,
                });

                (function startScormWatchPing() {
                    const packageId = scormFrame?.dataset?.packageId || '';
                    const enrollmentId = scormFrame?.dataset?.enrollmentId || '';
                    const csrfToken = scormFrame?.dataset?.csrfToken || '';
                    if (!packageId || !enrollmentId || !csrfToken) return;

                    function lessonIsActive() {
                        return document.visibilityState === 'visible';
                    }

                    function syncPlayback() {
                        const active = lessonIsActive();
                        function visit(win, depth) {
                            if (!win || depth > 6) return;
                            try {
                                win.document.querySelectorAll('video, audio').forEach((el) => {
                                    if (!el.__lmsPlayGuard) {
                                        el.__lmsPlayGuard = true;
                                        el.addEventListener('play', () => {
                                            if (!lessonIsActive()) {
                                                el.dataset.lmsHold = '1';
                                                el.pause();
                                            }
                                        });
                                    }
                                    if (!active) {
                                        if (!el.paused) {
                                            el.dataset.lmsHold = '1';
                                            el.pause();
                                        }
                                    } else if (el.dataset.lmsHold === '1') {
                                        delete el.dataset.lmsHold;
                                        el.play().catch(() => {});
                                    }
                                });
                                win.document.querySelectorAll('iframe').forEach((frame) => visit(frame.contentWindow, depth + 1));
                            } catch (_) {}
                        }
                        visit(window, 0);
                    }

                    function shouldPing() {
                        return lessonIsActive();
                    }

                    function clockToSeconds(text) {
                        const parts = String(text).split(':').map((part) => Number(part));
                        if (parts.length < 2 || parts.some((part) => !Number.isFinite(part))) return null;
                        if (parts.length === 3) return parts[0] * 3600 + parts[1] * 60 + parts[2];
                        return parts[0] * 60 + parts[1];
                    }

                    function playerElements(root) {
                        const out = [];
                        const walk = (node) => {
                            if (!node?.querySelectorAll) return;
                            node.querySelectorAll('*').forEach((el) => {
                                out.push(el);
                                if (el.shadowRoot) walk(el.shadowRoot);
                            });
                        };
                        walk(root);
                        return out;
                    }

                    function shortLabel(el) {
                        const bits = [el.getAttribute?.('aria-label'), el.getAttribute?.('title')];
                        if ((el.childElementCount || 0) <= 8) bits.push(el.textContent);
                        for (const bit of bits) {
                            const text = String(bit || '').replace(/\s+/g, ' ').trim();
                            if (text && text.length <= 40) return text;
                        }
                        return '';
                    }

                    function preferClock(found, position, duration) {
                        if (position === null || duration === null || duration <= 0 || position > duration + 1) return found;
                        if (!found || duration > found.duration || (duration === found.duration && position > found.position)) {
                            return { position, duration };
                        }
                        return found;
                    }

                    function readPlayerClock(win, depth) {
                        if (!win || depth > 6) return null;
                        let found = null;
                        const timeRe = /(\d{1,2}:\d{2}(?::\d{2})?)\s*[/／|]\s*(\d{1,2}:\d{2}(?::\d{2})?)/;
                        const loneRe = /^(\d{1,2}:\d{2}(?::\d{2})?)$/;
                        try {
                            const elements = playerElements(win.document);
                            elements.forEach((el) => {
                                const text = shortLabel(el);
                                const match = text.match(timeRe);
                                if (match) found = preferClock(found, clockToSeconds(match[1]), clockToSeconds(match[2]));
                                if (!el.children || el.children.length < 2 || el.children.length > 6) return;
                                const times = [...el.children].map((child) => {
                                    const label = String(child.textContent || '').replace(/\s+/g, ' ').trim().match(loneRe);
                                    return label ? clockToSeconds(label[1]) : null;
                                }).filter((value) => value !== null);
                                if (times.length >= 2) found = preferClock(found, times[0], times[times.length - 1]);
                            });
                            win.document.querySelectorAll('iframe').forEach((frame) => {
                                const inner = readPlayerClock(frame.contentWindow, depth + 1);
                                if (inner) found = preferClock(found, inner.position, inner.duration);
                            });
                        } catch (_) {}
                        return found;
                    }

                    function readSlideProgress(win, depth) {
                        if (!win || depth > 6) return false;
                        let done = false;
                        const consider = (text) => {
                            const match = String(text).match(/^(\d+)\s+di\s+(\d+)$/i) || String(text).match(/^(\d+)\s*\/\s*(\d+)$/);
                            if (!match) return;
                            const current = Number(match[1]);
                            const total = Number(match[2]);
                            if (total > 1 && current === total) done = true;
                        };
                        try {
                            playerElements(win.document).forEach((el) => {
                                const text = shortLabel(el);
                                if (text) consider(text);
                            });
                            if (!done) {
                                win.document.querySelectorAll('iframe').forEach((frame) => {
                                    if (readSlideProgress(frame.contentWindow, depth + 1)) done = true;
                                });
                            }
                        } catch (_) {}
                        return done;
                    }

                    let lastClockPosition = null;
                    let clockAdvancedAt = null;
                    let movedSincePing = false;
                    let pingInFlight = false;

                    function mediaSnapshot() {
                        function bestIn(win, depth) {
                            if (!win || depth > 6) return null;
                            let best = null;
                            try {
                                win.document.querySelectorAll('video, audio').forEach((el) => {
                                    const duration = Number(el.duration);
                                    const position = Number(el.currentTime);
                                    if (!Number.isFinite(duration) || duration < 1 || !Number.isFinite(position)) return;
                                    if (!best || duration > best.duration) {
                                        best = {
                                            position: Math.floor(position),
                                            duration: Math.round(duration),
                                            playing: !el.paused && !el.ended,
                                        };
                                    }
                                });
                                win.document.querySelectorAll('iframe').forEach((frame) => {
                                    const inner = bestIn(frame.contentWindow, depth + 1);
                                    if (inner && (!best || inner.duration > best.duration)) best = inner;
                                });
                            } catch (_) {}
                            return best;
                        }

                        const clock = readPlayerClock(scormFrame?.contentWindow, 0);
                        const slidesDone = readSlideProgress(scormFrame?.contentWindow, 0);
                        if (clock) {
                            if (lastClockPosition !== null && clock.position > lastClockPosition) {
                                clockAdvancedAt = Date.now();
                                movedSincePing = true;
                            }
                            lastClockPosition = clock.position;
                            const atEnd = slidesDone || clock.position >= clock.duration - 1;
                            return {
                                position: atEnd ? Math.round(clock.duration) : Math.floor(clock.position),
                                duration: Math.round(clock.duration),
                                playing: clockAdvancedAt !== null && (Date.now() - clockAdvancedAt) < 2500,
                                reachedEnd: atEnd,
                            };
                        }

                        if (slidesDone) {
                            return { position: 1, duration: 0, playing: false, reachedEnd: true };
                        }

                        const media = bestIn(scormFrame?.contentWindow, 0);
                        if (!media) return null;
                        media.reachedEnd = media.position >= media.duration - 1;
                        return media;
                    }

                    async function ping(forcedSnap) {
                        if (!shouldPing() || pingInFlight) return;
                        pingInFlight = true;
                        const snap = forcedSnap || mediaSnapshot();
                        try {
                            const res = await fetch('/api/scorm/track', {
                                method: 'PUT',
                                credentials: 'same-origin',
                                headers: {
                                    'Content-Type': 'application/json',
                                    Accept: 'application/json',
                                    'X-CSRF-TOKEN': csrfToken,
                                    'X-Requested-With': 'XMLHttpRequest',
                                    'X-Skip-Loader': '1',
                                },
                                body: JSON.stringify({
                                    package_id: packageId,
                                    enrollment_id: enrollmentId,
                                    data: { __event: 'ping' },
                                    ...(snap ? {
                                        media_playing: (snap.playing || movedSincePing) ? 1 : 0,
                                        media_position_seconds: snap.position,
                                        ...(snap.duration > 0 ? { media_duration_seconds: snap.duration } : {}),
                                        media_reached_end: snap.reachedEnd ? 1 : 0,
                                    } : {}),
                                }),
                            });
                            movedSincePing = false;
                            if (!res.ok || !snap?.reachedEnd) return;
                            const body = await res.json().catch(() => null);
                            if (body?.status === 'completed' || body?.status === 'passed') refreshScormStatus();
                        } catch (_) {}
                        finally { pingInFlight = false; }
                    }

                    function paintFromPlayer() {
                        const snap = mediaSnapshot();
                        if (!snap || snap.position <= 0) return;
                        if (snap.duration > 0) {
                            const pct = snap.reachedEnd
                                ? 99
                                : Math.min(99, Math.floor((snap.position / snap.duration) * 100));
                            paintLessonProgress(pct);
                        }
                        if (snap.reachedEnd) ping(snap);
                    }

                    document.addEventListener('visibilitychange', syncPlayback);
                    syncPlayback();
                    setInterval(() => {
                        syncPlayback();
                        paintFromPlayer();
                    }, 1000);
                    ping();
                    setInterval(ping, 10000);
                })();

                const hadNextButton = @json(! empty($nextLessonId));
                const lessonAlreadyCompleted = @json($completedLessonIds->contains($lesson->id));
                const completionReloadKey = 'scorm-completion-reload:{{ $lesson->id }}';
                if (!lessonAlreadyCompleted) sessionStorage.removeItem(completionReloadKey);

                function paintLessonProgress(pct) {
                    if (pct === null || pct === undefined || Number.isNaN(Number(pct))) return;
                    const value = Math.max(0, Math.min(100, Math.round(Number(pct))));
                    const current = document.querySelector('[data-current-lesson="1"]');
                    const bar = current?.querySelector('progress');
                    if (bar) {
                        bar.value = value;
                        bar.setAttribute('aria-label', 'Progresso lezione ' + value + ' percento');
                    }
                    const label = current?.querySelector('[data-lesson-pct]');
                    if (label) {
                        label.textContent = value + '%';
                        label.classList.toggle('hidden', value <= 0);
                    }
                    const bars = [...document.querySelectorAll('progress[data-required-lesson="1"]')];
                    if (!bars.length) return;
                    const avg = Math.min(100, Math.floor(bars.reduce((sum, node) => sum + Number(node.value || 0), 0) / bars.length));
                    const wrap = document.querySelector('[data-course-progress]');
                    const ring = document.querySelector('[data-course-progress-ring]');
                    const ringLabel = document.querySelector('[data-course-progress-label]');
                    if (ringLabel) ringLabel.textContent = avg + '%';
                    if (wrap) {
                        wrap.setAttribute('aria-valuenow', String(avg));
                        wrap.setAttribute('aria-label', 'Progresso corso ' + avg + ' percento');
                    }
                    if (ring) {
                        const circumference = Number(ring.getAttribute('data-circumference') || 0);
                        ring.setAttribute('stroke-dashoffset', String(circumference * (1 - avg / 100)));
                    }
                }

                async function refreshScormStatus() {
                    const packageId = scormFrame?.dataset?.packageId || '';
                    const enrollmentId = scormFrame?.dataset?.enrollmentId || '';
                    if (!packageId || !enrollmentId) return;
                    try {
                        const url = new URL('/api/scorm/status', window.location.origin);
                        url.searchParams.set('package_id', packageId);
                        url.searchParams.set('enrollment_id', enrollmentId);
                        const res = await fetch(url.toString(), {
                            headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-Skip-Loader': '1' },
                            credentials: 'same-origin',
                        });
                        if (!res.ok) return;
                        const data = await res.json();
                        const st = String(data?.status || '');
                        if (st === 'completed' || st === 'passed') {
                            paintLessonProgress(100);
                        }
                        // Alla chiusura si apre la lezione successiva. Si resta qui solo
                        // se non ce n'è un'altra, per mostrare il certificato.
                        // Riaprire una lezione già conclusa non deve saltare avanti.
                        if ((st === 'completed' || st === 'passed') && !hadNextButton && !lessonAlreadyCompleted && sessionStorage.getItem(completionReloadKey) !== 'done') {
                            sessionStorage.setItem(completionReloadKey, 'done');
                            const nextUrl = typeof data?.next_lesson_url === 'string' ? data.next_lesson_url : '';
                            setTimeout(() => {
                                if (nextUrl !== '') window.location.assign(nextUrl);
                                else window.location.reload();
                            }, 400);
                        }
                    } catch (_) {}
                }

                refreshScormStatus();
                setInterval(refreshScormStatus, 8000);
            </script>
        @else
            <div class="learner-stage-frame p-4">
                <x-ui.alert type="warning">
                    Pacchetto SCORM non disponibile.
                </x-ui.alert>
            </div>
        @endif
    </x-lesson-player-layout>
</x-layouts.tenant>
