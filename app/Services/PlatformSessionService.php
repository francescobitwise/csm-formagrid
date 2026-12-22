<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PlatformSessionService
{
    public function recordHit(string $userId, Carbon $occurredAt, ?string $ipAddress = null, ?string $userAgent = null): void
    {
        $gapSeconds = max(60, (int) config('analytics.watch_time_session_gap_seconds', 1800));

        $latest = DB::table('platform_sessions')
            ->where('user_id', $userId)
            ->orderByDesc('ended_at')
            ->lockForUpdate()
            ->first();

        $shouldAppend = false;
        $delta = 0;
        $endedAt = null;
        if ($latest && isset($latest->ended_at)) {
            $endedAt = Carbon::parse($latest->ended_at);
            $gap = $occurredAt->getTimestamp() - $endedAt->getTimestamp();
            $shouldAppend = $gap >= 0 && $gap <= $gapSeconds;
            // Cap: avoid counting long background tabs
            $delta = max(0, min(60, $gap));
        }

        if (! $latest || ! $shouldAppend) {
            DB::table('platform_sessions')->insert([
                'id' => (string) Str::uuid(),
                'user_id' => $userId,
                'started_at' => $occurredAt,
                'ended_at' => $occurredAt,
                'total_seconds' => 0,
                'ip_address' => $ipAddress,
                'user_agent' => $userAgent ? mb_substr($userAgent, 0, 2000) : null,
                'created_at' => $occurredAt,
                'updated_at' => $occurredAt,
            ]);
            return;
        }

        DB::table('platform_sessions')
            ->where('id', $latest->id)
            ->update([
                'ended_at' => $endedAt && $endedAt->greaterThan($occurredAt) ? $latest->ended_at : $occurredAt,
                'total_seconds' => DB::raw('total_seconds + '.(int) $delta),
                'ip_address' => $ipAddress ?: ($latest->ip_address ?? null),
                'user_agent' => $userAgent ? mb_substr($userAgent, 0, 2000) : ($latest->user_agent ?? null),
                'updated_at' => $occurredAt,
            ]);
    }

    public function createManual(
        string $userId,
        Carbon $startedAt,
        Carbon $endedAt,
        int $totalSeconds,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): string {
        $id = (string) Str::uuid();
        $now = now();
        $startedAt = $startedAt->copy()->utc();
        $endedAt = $endedAt->copy()->utc();
        $userAgent = trim((string) $userAgent);

        DB::table('platform_sessions')->insert([
            'id' => $id,
            'user_id' => $userId,
            'started_at' => $startedAt,
            'ended_at' => $endedAt,
            'total_seconds' => max(0, $totalSeconds),
            'ip_address' => $this->blankToNull($ipAddress),
            'user_agent' => $userAgent === '' ? 'manual' : mb_substr($userAgent, 0, 2000),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $id;
    }

    public function updateManual(
        string $sessionId,
        string $userId,
        Carbon $startedAt,
        Carbon $endedAt,
        int $totalSeconds,
        ?string $ipAddress = null,
    ): bool {
        $current = DB::table('platform_sessions')
            ->where('id', $sessionId)
            ->where('user_id', $userId)
            ->first();

        if (! $current) {
            return false;
        }

        DB::table('platform_sessions')
            ->where('id', $sessionId)
            ->where('user_id', $userId)
            ->update([
                'started_at' => $startedAt->copy()->utc(),
                'ended_at' => $endedAt->copy()->utc(),
                'total_seconds' => max(0, $totalSeconds),
                'ip_address' => $this->blankToNull($ipAddress),
                'updated_at' => now(),
            ]);

        return true;
    }

    public function deleteManual(string $sessionId, string $userId): bool
    {
        return DB::table('platform_sessions')
            ->where('id', $sessionId)
            ->where('user_id', $userId)
            ->delete() > 0;
    }

    public function deleteAll(string $userId): int
    {
        return DB::table('platform_sessions')
            ->where('user_id', $userId)
            ->delete();
    }

    private function blankToNull(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}

