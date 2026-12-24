<?php

declare(strict_types=1);

namespace App\Support;

final class CsvDuration
{
    /**
     * Solo hh:mm:ss → secondi. Vuoto → 0. Non valido → null.
     */
    public static function clockToSeconds(string $raw): ?int
    {
        $raw = trim($raw);
        if ($raw === '') {
            return 0;
        }

        $compact = str_replace(' ', '', $raw);
        if (preg_match('/^(\d+):([0-5]?\d):([0-5]?\d)$/', $compact, $parts) !== 1) {
            return null;
        }

        $hours = (int) $parts[1];
        if ($hours > 1_000_000) {
            return null;
        }

        return $hours * 3600 + ((int) $parts[2]) * 60 + (int) $parts[3];
    }

    public static function formatClock(int $seconds): string
    {
        $seconds = max(0, $seconds);

        return sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
    }

    /**
     * Durata CSV → secondi.
     * Accetta hh:mm:ss oppure minuti numerici (anche decimali).
     * Vuoto → 0. Non valido → null.
     */
    public static function toSeconds(string $raw): ?int
    {
        $clock = self::clockToSeconds($raw);
        if ($clock !== null || trim($raw) === '' || str_contains($raw, ':')) {
            return $clock;
        }

        $compact = str_replace(' ', '', $raw);
        if (str_contains($compact, ',') && str_contains($compact, '.')) {
            $compact = str_replace('.', '', $compact);
            $compact = str_replace(',', '.', $compact);
        } else {
            $compact = str_replace(',', '.', $compact);
        }

        if (! is_numeric($compact)) {
            return null;
        }

        $minutes = (float) $compact;
        if ($minutes < 0 || $minutes > 1_000_000) {
            return null;
        }

        return (int) round($minutes * 60);
    }
}
