@props([
    'from' => null,
    'to' => null,
])

@php
    $fromValue = old('from', $from ?? '');
    $toValue = old('to', $to ?? '');
@endphp

<div {{ $attributes->class('border-b border-base-300 px-4 py-4 lg:px-6') }}>
    <form method="get" class="flex flex-wrap items-end gap-2">
        <label class="flex flex-col gap-1 text-xs text-base-content/70">
            Dal
            <input type="date" name="from" value="{{ $fromValue }}" class="input input-bordered input-sm">
        </label>
        <label class="flex flex-col gap-1 text-xs text-base-content/70">
            Al
            <input type="date" name="to" value="{{ $toValue }}" class="input input-bordered input-sm">
        </label>
        <button type="submit" class="btn btn-outline btn-sm">Filtra</button>
        @if ($from || $to)
            <a href="{{ url()->current() }}" class="btn btn-ghost btn-sm">Tutte le date</a>
        @endif
        {{ $slot }}
    </form>
    <p class="mt-2 text-xs text-base-content/60">Stampa e totali usano le sessioni e gli accessi iniziati in questi giorni, ora italiana. Senza date esce tutto.</p>
    @error('from')
        <p class="mt-2 text-xs text-error">{{ $message }}</p>
    @enderror
    @error('to')
        <p class="mt-2 text-xs text-error">{{ $message }}</p>
    @enderror
</div>
