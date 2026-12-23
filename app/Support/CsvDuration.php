<?php

declare(strict_types=1);

namespace App\Support;

final class CsvDuration
{
    /**
     * Durata CSV → secondi.
     * Accetta hh:mm:ss oppure minuti numerici (anche decimali).
     * Vuoto → 0. Non valido → null.
     */
    public static function toSeconds(string $raw): ?int
    {
        $raw = trim($raw);
        if ($raw === '') {
            return 0;
        }

        $compact = str_replace(' ', '', $raw);
        if (preg_match('/^(\d+):([0-5]?\d):([0-5]?\d)$/', $compact, $parts) === 1) {
            $hours = (int) $parts[1];
            $minutes = (int) $parts[2];
            $seconds = (int) $parts[3];

            if ($hours > 1_000_000) {
                return null;
            }

            return $hours * 3600 + $minutes * 60 + $seconds;
        }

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
