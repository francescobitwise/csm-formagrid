@php
    $prefix = (string) ($prefix ?? 'session');
    $startedValue = (string) ($started ?? '');
    $endedValue = (string) ($ended ?? '');
    $videoValue = (string) ($videoDuration ?? '00:00:00');
    $scormValue = (string) ($scormDuration ?? '00:00:00');
    $selectedLesson = (string) ($lessonId ?? '');
    $ipValue = (string) ($ipAddress ?? '');
    $userAgentValue = (string) ($userAgent ?? '');
@endphp

<div class="grid gap-3 sm:grid-cols-2">
    <div class="form-control w-full">
        <label class="label py-1" for="started_at_{{ $prefix }}">
            <span class="label-text text-xs font-semibold">Inizio</span>
        </label>
        <input id="started_at_{{ $prefix }}" type="datetime-local" step="1" name="started_at" required
               value="{{ $startedValue }}"
               class="input input-bordered w-full input-sm">
    </div>
    <div class="form-control w-full">
        <label class="label py-1" for="ended_at_{{ $prefix }}">
            <span class="label-text text-xs font-semibold">Fine</span>
        </label>
        <input id="ended_at_{{ $prefix }}" type="datetime-local" step="1" name="ended_at" required
               value="{{ $endedValue }}"
               class="input input-bordered w-full input-sm">
    </div>
    <div class="form-control w-full">
        <label class="label py-1" for="video_duration_{{ $prefix }}">
            <span class="label-text text-xs font-semibold">Durata video</span>
        </label>
        <input id="video_duration_{{ $prefix }}" type="text" name="video_duration" required
               value="{{ $videoValue }}" placeholder="hh:mm:ss" inputmode="numeric"
               class="input input-bordered w-full input-sm font-mono">
    </div>
    <div class="form-control w-full">
        <label class="label py-1" for="scorm_duration_{{ $prefix }}">
            <span class="label-text text-xs font-semibold">Durata SCORM</span>
        </label>
        <input id="scorm_duration_{{ $prefix }}" type="text" name="scorm_duration" required
               value="{{ $scormValue }}" placeholder="hh:mm:ss" inputmode="numeric"
               class="input input-bordered w-full input-sm font-mono">
    </div>
</div>
<div class="form-control w-full">
    <label class="label py-1" for="lesson_id_{{ $prefix }}">
        <span class="label-text text-xs font-semibold">Lezione</span>
    </label>
    <select id="lesson_id_{{ $prefix }}" name="lesson_id" class="select select-bordered w-full select-sm">
        <option value="">Nessuna lezione</option>
        @foreach ($lessons as $lesson)
            <option value="{{ $lesson->id }}" @selected($selectedLesson === (string) $lesson->id)>
                {{ $lesson->title }}
            </option>
        @endforeach
    </select>
</div>
<div class="grid gap-3 sm:grid-cols-2">
    <div class="form-control w-full">
        <label class="label py-1" for="ip_address_{{ $prefix }}">
            <span class="label-text text-xs font-semibold">IP</span>
        </label>
        <input id="ip_address_{{ $prefix }}" type="text" name="ip_address" value="{{ $ipValue }}"
               maxlength="45" placeholder="Facoltativo"
               class="input input-bordered w-full input-sm font-mono">
    </div>
    <div class="form-control w-full">
        <label class="label py-1" for="user_agent_{{ $prefix }}">
            <span class="label-text text-xs font-semibold">User agent</span>
        </label>
        <input id="user_agent_{{ $prefix }}" type="text" name="user_agent" value="{{ $userAgentValue }}"
               maxlength="2000" placeholder="Facoltativo, altrimenti Manuale"
               class="input input-bordered w-full input-sm">
    </div>
</div>
