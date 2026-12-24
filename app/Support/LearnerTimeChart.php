<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

final class LearnerTimeChart
{
    /**
     * @param  iterable<int, object>  $sessions
     * @param  iterable<int, object>  $platformSessions
     * @return array{
     *     session_seconds: int,
     *     platform_seconds: int,
     *     labels: list<string>,
     *     session_seconds_by_day: list<int>,
     *     platform_seconds_by_day: list<int>,
     *     days: list<array{date: string, label: string, session_seconds: int, platform_seconds: int}>
     * }
     */
    public static function from(iterable $sessions, iterable $platformSessions): array
    {
        $sessions = Collection::make($sessions);
        $platformSessions = Collection::make($platformSessions);
        $days = [];

        foreach ($sessions as $session) {
            $start = self::rome($session->started_at ?? null);
            if ($start === null) {
                continue;
            }

            $date = $start->toDateString();
            $days[$date] ??= self::emptyDay($start);
            $days[$date]['session_seconds'] += max(0, (int) ($session->total_seconds ?? 0));
        }

        foreach ($platformSessions as $access) {
            $start = self::rome($access->started_at ?? null);
            if ($start === null) {
                continue;
            }

            $date = $start->toDateString();
            $days[$date] ??= self::emptyDay($start);
            $days[$date]['platform_seconds'] += max(0, (int) ($access->total_seconds ?? 0));
        }

        ksort($days);
        $normalized = array_values($days);

        return [
            'session_seconds' => (int) $sessions->sum(fn ($row) => (int) ($row->total_seconds ?? 0)),
            'platform_seconds' => (int) $platformSessions->sum(fn ($row) => (int) ($row->total_seconds ?? 0)),
            'labels' => array_map(fn (array $day) => $day['label'], $normalized),
            'session_seconds_by_day' => array_map(fn (array $day) => $day['session_seconds'], $normalized),
            'platform_seconds_by_day' => array_map(fn (array $day) => $day['platform_seconds'], $normalized),
            'days' => $normalized,
        ];
    }

    public static function formatSeconds(int $seconds): string
    {
        $seconds = max(0, $seconds);
        $h = intdiv($seconds, 3600);
        $m = intdiv($seconds % 3600, 60);
        $s = $seconds % 60;

        if ($h > 0) {
            return $h.'h '.$m.'m '.$s.'s';
        }
        if ($m > 0) {
            return $m.'m '.$s.'s';
        }

        return $s.'s';
    }

    /**
     * @return array{date: string, label: string, session_seconds: int, platform_seconds: int}
     */
    private static function emptyDay(Carbon $day): array
    {
        return [
            'date' => $day->toDateString(),
            'label' => $day->format('d/m'),
            'session_seconds' => 0,
            'platform_seconds' => 0,
        ];
    }

    private static function rome(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        return Carbon::parse((string) $value, 'UTC')->timezone('Europe/Rome');
    }
}
