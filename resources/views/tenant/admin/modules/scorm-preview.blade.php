<x-layouts.tenant :title="$lesson->title.' — Anteprima SCORM'">
    <header class="border-b border-base-300 bg-base-100 px-4 py-5 lg:px-6">
        <div class="mb-3 flex flex-wrap items-center gap-2 text-xs text-base-content/50">
            <a href="{{ route('tenant.admin.modules.index') }}" class="link link-hover">Moduli</a>
            <i class="ph ph-caret-right text-[10px]" aria-hidden="true"></i>
            <a href="{{ route('tenant.admin.modules.lessons', $module) }}" class="link link-hover">{{ $module->title }}</a>
            <i class="ph ph-caret-right text-[10px]" aria-hidden="true"></i>
            <span class="text-base-content/70">Anteprima SCORM</span>
        </div>

        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0">
                <h1 class="text-2xl font-semibold tracking-tight text-base-content sm:text-3xl">{{ $lesson->title }}</h1>
                <p class="mt-1 max-w-2xl text-sm text-base-content/60">
                    Anteprima del pacchetto. Non registra tempi né progresso.
                </p>
            </div>
            <a href="{{ route('tenant.admin.modules.lessons', $module) }}" class="btn btn-outline btn-sm shrink-0">
                Torna alle lezioni
            </a>
        </div>
    </header>

    @php
        $slideW = (int) (data_get($lesson->scormPackage->manifest, 'slide_width') ?: 16);
        $slideH = (int) (data_get($lesson->scormPackage->manifest, 'slide_height') ?: 9);
        if ($slideW < 1 || $slideH < 1) {
            $slideW = 16;
            $slideH = 9;
        }
    @endphp

    <div class="mx-auto w-full max-w-5xl px-4 py-6 lg:px-6">
        <div
            class="learner-scorm-shell overflow-hidden rounded-2xl ring-1 ring-base-300/40"
            style="--scorm-ar-w: {{ $slideW }}; --scorm-ar-h: {{ $slideH }};"
        >
            <iframe
                id="scorm-frame"
                title="{{ $lesson->title }}"
                src="{{ route('tenant.admin.modules.lessons.scorm.file', ['module' => $module, 'lesson' => $lesson, 'path' => $launchPath]) }}"
                class="learner-scorm-frame"
                allowfullscreen
            ></iframe>
        </div>
    </div>
</x-layouts.tenant>
