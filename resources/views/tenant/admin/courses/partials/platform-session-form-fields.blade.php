@php
    $prefix = (string) ($prefix ?? 'platform');
    $startedValue = (string) ($started ?? '');
    $endedValue = (string) ($ended ?? '');
    $permanenceValue = (string) ($permanence ?? '00:00:00');
    $ipValue = (string) ($ipAddress ?? '');
@endphp

<div class="grid gap-3 sm:grid-cols-2">
    <div class="form-control w-full">
        <label class="label py-1" for="platform_started_at_{{ $prefix }}">
            <span class="label-text text-xs font-semibold">Ingresso</span>
        </label>
        <input id="platform_started_at_{{ $prefix }}" type="datetime-local" step="1" name="started_at" required
               value="{{ $startedValue }}"
               class="input input-bordered w-full input-sm">
    </div>
    <div class="form-control w-full">
        <label class="label py-1" for="platform_ended_at_{{ $prefix }}">
            <span class="label-text text-xs font-semibold">Uscita</span>
        </label>
        <input id="platform_ended_at_{{ $prefix }}" type="datetime-local" step="1" name="ended_at" required
               value="{{ $endedValue }}"
               class="input input-bordered w-full input-sm">
    </div>
</div>
<div class="form-control w-full">
    <label class="label py-1" for="permanence_{{ $prefix }}">
        <span class="label-text text-xs font-semibold">Permanenza</span>
    </label>
    <input id="permanence_{{ $prefix }}" type="text" name="permanence" required
           value="{{ $permanenceValue }}" placeholder="hh:mm:ss" inputmode="numeric"
           class="input input-bordered w-full input-sm font-mono">
</div>
<div class="form-control w-full">
    <label class="label py-1" for="platform_ip_address_{{ $prefix }}">
        <span class="label-text text-xs font-semibold">IP</span>
    </label>
    <input id="platform_ip_address_{{ $prefix }}" type="text" name="ip_address" value="{{ $ipValue }}"
           maxlength="45" placeholder="Facoltativo"
           class="input input-bordered w-full input-sm font-mono">
</div>
