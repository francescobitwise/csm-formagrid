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
                    Il pacchetto viene letto dal sito. Il bucket resta chiuso e questa visione non conta come progresso allievo.
                </p>
            </div>
            <a href="{{ route('tenant.admin.modules.lessons', $module) }}" class="btn btn-outline btn-sm shrink-0">
                Torna alle lezioni
            </a>
        </div>
    </header>

    <div class="mx-auto max-w-5xl px-4 py-6 lg:px-6">
        <div
            class="learner-scorm-shell overflow-hidden rounded-2xl ring-1 ring-base-300/40"
            style="--scorm-ar-w: {{ $slideW }}; --scorm-ar-h: {{ $slideH }};"
        >
            <script>
                (function () {
                    var state = {};
                    var defaults = {
                        "cmi.core.lesson_status": "not attempted",
                        "cmi.completion_status": "unknown",
                        "cmi.success_status": "unknown",
                        "cmi.core.lesson_mode": "normal",
                        "cmi.mode": "normal",
                        "cmi.core.credit": "credit",
                        "cmi.credit": "credit"
                    };
                    function getValue(key) {
                        if (Object.prototype.hasOwnProperty.call(state, key)) return state[key] == null ? "" : String(state[key]);
                        if (key === "cmi.core.entry" || key === "cmi.entry") return state["cmi.suspend_data"] ? "resume" : "ab-initio";
                        return Object.prototype.hasOwnProperty.call(defaults, key) ? defaults[key] : "";
                    }
                    function setValue(key, value) {
                        state[key] = value;
                        return "true";
                    }
                    var api12 = {
                        LMSInitialize: function () {
                            if (!state["cmi.core.lesson_status"]) state["cmi.core.lesson_status"] = "incomplete";
                            return "true";
                        },
                        LMSFinish: function () { return "true"; },
                        LMSGetValue: getValue,
                        LMSSetValue: setValue,
                        LMSCommit: function () { return "true"; },
                        LMSGetLastError: function () { return "0"; },
                        LMSGetErrorString: function () { return ""; },
                        LMSGetDiagnostic: function () { return ""; }
                    };
                    var api2004 = {
                        Initialize: function () { return api12.LMSInitialize(); },
                        Terminate: function () { return api12.LMSFinish(); },
                        GetValue: getValue,
                        SetValue: setValue,
                        Commit: function () { return api12.LMSCommit(); },
                        GetLastError: function () { return "0"; },
                        GetErrorString: function () { return ""; },
                        GetDiagnostic: function () { return ""; }
                    };
                    window.API = api12;
                    window.API_1484_11 = api2004;
                })();
            </script>
            <iframe
                id="scorm-frame"
                title="{{ $lesson->title }}"
                src="{{ $frameUrl }}"
                class="learner-scorm-frame"
                allow="autoplay; fullscreen; unload; encrypted-media; picture-in-picture"
                allowfullscreen
            ></iframe>
        </div>
    </div>
</x-layouts.tenant>
