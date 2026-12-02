@props([
    'name',
    'items' => [],
    'selected' => [],
    'searchPlaceholder' => 'Cerca',
])

@php
    $pickerId = 'picker-'.substr(md5($name), 0, 10);
    $selectedIds = array_fill_keys(array_map(static fn ($id) => (string) $id, (array) $selected), true);
    $rows = [];
    foreach ($items as $item) {
        $id = (string) (is_array($item) ? ($item['id'] ?? '') : ($item->id ?? ''));
        if ($id === '') {
            continue;
        }
        $label = trim((string) (is_array($item) ? ($item['label'] ?? '') : ($item->label ?? '')));
        $hint = trim((string) (is_array($item) ? ($item['hint'] ?? '') : ($item->hint ?? '')));
        $rows[] = [
            'id' => $id,
            'label' => $label !== '' ? $label : $id,
            'hint' => $hint,
            'selected' => isset($selectedIds[$id]),
            'search' => mb_strtolower(trim($label.' '.$hint)),
        ];
    }
    usort($rows, static function (array $a, array $b): int {
        if ($a['selected'] !== $b['selected']) {
            return $a['selected'] ? -1 : 1;
        }

        return strcasecmp($a['label'], $b['label']);
    });
@endphp

<div id="{{ $pickerId }}" class="rounded-xl border border-base-300 bg-base-100" data-assignment-picker>
    <div class="flex flex-col gap-2 border-b border-base-300 p-3">
        <input
            type="search"
            class="input input-bordered input-sm w-full"
            placeholder="{{ $searchPlaceholder }}"
            autocomplete="off"
            data-picker-search
        >
        <div class="flex flex-wrap items-center gap-2">
            <span class="text-xs font-medium text-base-content/70" data-picker-count>0 selezionati</span>
            <button type="button" class="btn btn-ghost btn-xs" data-picker-all>Seleziona visibili</button>
            <button type="button" class="btn btn-ghost btn-xs" data-picker-clear>Deseleziona visibili</button>
            <label class="ml-auto flex cursor-pointer items-center gap-2 text-xs text-base-content/70">
                <input type="checkbox" class="checkbox checkbox-xs" data-picker-only>
                Solo selezionati
            </label>
        </div>
    </div>

    <div class="max-h-72 overflow-y-auto">
        @forelse ($rows as $row)
            <label class="flex cursor-pointer items-start gap-3 border-b border-base-300/60 px-3 py-2 last:border-b-0 hover:bg-base-200/70" data-picker-row data-search="{{ $row['search'] }}">
                <input
                    type="checkbox"
                    name="{{ $name }}"
                    value="{{ $row['id'] }}"
                    class="checkbox checkbox-sm checkbox-primary mt-0.5"
                    @checked($row['selected'])
                >
                <span class="min-w-0 flex-1">
                    <span class="block truncate text-sm text-base-content" title="{{ $row['label'] }}">{{ $row['label'] }}</span>
                    @if ($row['hint'] !== '')
                        <span class="block truncate text-xs text-base-content/55" title="{{ $row['hint'] }}">{{ $row['hint'] }}</span>
                    @endif
                </span>
            </label>
        @empty
            <p class="px-3 py-6 text-sm text-base-content/60">Nessun elemento disponibile.</p>
        @endforelse
        <p class="hidden px-3 py-6 text-sm text-base-content/60" data-picker-empty>Nessun risultato per questa ricerca.</p>
    </div>
</div>

<script>
    (() => {
        const root = document.getElementById(@json($pickerId));
        if (!root || root.dataset.pickerReady === '1') return;
        root.dataset.pickerReady = '1';

        const search = root.querySelector('[data-picker-search]');
        const only = root.querySelector('[data-picker-only]');
        const count = root.querySelector('[data-picker-count]');
        const empty = root.querySelector('[data-picker-empty]');
        const rows = [...root.querySelectorAll('[data-picker-row]')];

        const apply = () => {
            const query = (search?.value || '').trim().toLowerCase();
            const selectedOnly = Boolean(only?.checked);
            let visible = 0;
            let selected = 0;
            rows.forEach((row) => {
                const box = row.querySelector('input[type="checkbox"]');
                const isSelected = Boolean(box?.checked);
                if (isSelected) selected += 1;
                const haystack = row.dataset.search || '';
                const show = (query === '' || haystack.includes(query)) && (!selectedOnly || isSelected);
                row.hidden = !show;
                if (show) visible += 1;
            });
            if (empty) empty.classList.toggle('hidden', visible !== 0 || rows.length === 0);
            if (count) count.textContent = selected + (selected === 1 ? ' selezionato' : ' selezionati');
        };

        const setVisible = (checked) => {
            rows.forEach((row) => {
                if (row.hidden) return;
                const box = row.querySelector('input[type="checkbox"]');
                if (box) box.checked = checked;
            });
            apply();
        };

        search?.addEventListener('input', apply);
        only?.addEventListener('change', apply);
        root.querySelector('[data-picker-all]')?.addEventListener('click', () => setVisible(true));
        root.querySelector('[data-picker-clear]')?.addEventListener('click', () => setVisible(false));
        root.addEventListener('change', (event) => {
            if (event.target instanceof HTMLInputElement && event.target.type === 'checkbox' && event.target.name) {
                apply();
            }
        });
        apply();
    })();
</script>
