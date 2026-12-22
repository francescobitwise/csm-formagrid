<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class WatchTimeSessionTimezoneRepairService
{
    public const SETTING_KEY = 'watch_time_admin_timezone_repaired_at';

    /**
     * @return array{sessions: int, enrollments: int, users: int, skipped: int, already_done: bool}
     */
    public function repair(bool $dryRun = false, bool $force = false): array
    {
        $alreadyDone = Setting::get(self::SETTING_KEY) !== null;
        if ($alreadyDone && ! $force && ! $dryRun) {
            return [
                'sessions' => 0,
                'enrollments' => 0,
                'users' => 0,
                'skipped' => 0,
                'already_done' => true,
            ];
        }

        $sessionFixes = $this->sessionFixes();
        $enrollmentFixes = $this->enrollmentFixes();
        $userFixes = $this->userFixes();

        if (! $dryRun) {
            DB::transaction(function () use ($sessionFixes, $enrollmentFixes, $userFixes): void {
                foreach ($sessionFixes as $fix) {
                    DB::table('watch_time_sessions')
                        ->where('id', $fix['id'])
                        ->update([
                            'started_at' => $fix['started_at'],
                            'ended_at' => $fix['ended_at'],
                        ]);
                }

                foreach ($enrollmentFixes as $fix) {
                    DB::table('enrollments')
                        ->where('id', $fix['id'])
                        ->update(['enrolled_at' => $fix['enrolled_at']]);
                }

                foreach ($userFixes as $fix) {
                    DB::table('users')
                        ->where('id', $fix['id'])
                        ->update(['created_at' => $fix['created_at']]);
                }

                Setting::put(self::SETTING_KEY, now()->utc()->toIso8601String());
            });
        }

        return [
            'sessions' => count($sessionFixes),
            'enrollments' => count($enrollmentFixes),
            'users' => count($userFixes),
            'skipped' => 0,
            'already_done' => false,
        ];
    }

    /**
     * @return list<array{id: string, started_at: string, ended_at: string}>
     */
    public function sessionFixes(): array
    {
        if (! Schema::hasTable('watch_time_sessions')) {
            return [];
        }

        $updatesBySession = $this->successfulSessionUpdates();
        $creates = $this->successfulSessionCreates();
        $fixes = [];

        $sessions = DB::table('watch_time_sessions')->orderBy('created_at')->get();
        foreach ($sessions as $session) {
            $id = strtolower((string) $session->id);
            $storedStart = $this->wallClock((string) $session->started_at);
            $storedEnd = $this->wallClock((string) $session->ended_at);
            $intended = null;

            if (isset($updatesBySession[$id][0])) {
                $first = $updatesBySession[$id][0];
                $last = $updatesBySession[$id][array_key_last($updatesBySession[$id])];
                if ($this->sameWallClock($storedStart, $last['started_at']) && $this->sameWallClock($storedEnd, $last['ended_at'])) {
                    $intended = $first;
                }
            }

            if ($intended === null && $this->wasAdminCreated($session)) {
                $matchedCreate = $this->matchCreate($session, $creates);
                if ($matchedCreate !== null
                    && $this->sameWallClock($storedStart, $matchedCreate['started_at'])
                    && $this->sameWallClock($storedEnd, $matchedCreate['ended_at'])) {
                    $intended = $matchedCreate;
                } elseif ($updatesBySession[$id] ?? [] === []) {
                    $intended = [
                        'started_at' => $storedStart,
                        'ended_at' => $storedEnd,
                    ];
                }
            }

            if ($intended === null) {
                continue;
            }

            $startedAt = $this->romeWallClockToUtc($intended['started_at']);
            $endedAt = $this->romeWallClockToUtc($intended['ended_at']);
            if ($startedAt === $storedStart && $endedAt === $storedEnd) {
                continue;
            }

            $fixes[] = [
                'id' => $id,
                'started_at' => $startedAt,
                'ended_at' => $endedAt,
            ];
        }

        return $fixes;
    }

    /**
     * @return list<array{id: string, enrolled_at: string}>
     */
    public function enrollmentFixes(): array
    {
        if (! Schema::hasTable('enrollments') || ! Schema::hasTable('staff_audit_logs')) {
            return [];
        }

        $fixes = [];
        $logs = $this->successfulLogs('tenant.admin.courses.learners.enrolled-at.update');
        $latestByEnrollment = [];
        foreach ($logs as $log) {
            $enrollmentId = $this->enrollmentIdFromPath((string) $log->path);
            $submitted = $this->metadataString($log, 'enrolled_at');
            if ($enrollmentId === null || $submitted === null) {
                continue;
            }
            $latestByEnrollment[$enrollmentId] = $submitted;
        }

        foreach ($latestByEnrollment as $enrollmentId => $submitted) {
            $row = DB::table('enrollments')->where('id', $enrollmentId)->first();
            if (! $row || ! isset($row->enrolled_at)) {
                continue;
            }
            $stored = $this->wallClock((string) $row->enrolled_at);
            if (! $this->sameWallClock($stored, $submitted)) {
                continue;
            }
            $utc = $this->romeWallClockToUtc($submitted);
            if ($utc === $stored) {
                continue;
            }
            $fixes[] = [
                'id' => $enrollmentId,
                'enrolled_at' => $utc,
            ];
        }

        return $fixes;
    }

    /**
     * @return list<array{id: string, created_at: string}>
     */
    public function userFixes(): array
    {
        if (! Schema::hasTable('users') || ! Schema::hasTable('staff_audit_logs')) {
            return [];
        }

        $fixes = [];
        $logs = $this->successfulLogs('tenant.admin.courses.learners.registered-at.update');
        $latestByUser = [];
        foreach ($logs as $log) {
            $enrollmentId = $this->enrollmentIdFromPath((string) $log->path);
            $submitted = $this->metadataString($log, 'registered_at');
            if ($enrollmentId === null || $submitted === null) {
                continue;
            }
            $userId = DB::table('enrollments')->where('id', $enrollmentId)->value('user_id');
            if (! is_string($userId) || $userId === '') {
                continue;
            }
            $latestByUser[$userId] = $submitted;
        }

        foreach ($latestByUser as $userId => $submitted) {
            $row = DB::table('users')->where('id', $userId)->first();
            if (! $row || ! isset($row->created_at)) {
                continue;
            }
            $stored = $this->wallClock((string) $row->created_at);
            if (! $this->sameWallClock($stored, $submitted)) {
                continue;
            }
            $utc = $this->romeWallClockToUtc($submitted);
            if ($utc === $stored) {
                continue;
            }
            $fixes[] = [
                'id' => $userId,
                'created_at' => $utc,
            ];
        }

        return $fixes;
    }

    /**
     * @return array<string, list<array{started_at: string, ended_at: string}>>
     */
    private function successfulSessionUpdates(): array
    {
        $bySession = [];
        foreach ($this->successfulLogs('tenant.admin.courses.learners.time.sessions.update') as $log) {
            $sessionId = $this->sessionIdFromPath((string) $log->path);
            $started = $this->metadataString($log, 'started_at');
            $ended = $this->metadataString($log, 'ended_at');
            if ($sessionId === null || $started === null || $ended === null) {
                continue;
            }
            $bySession[$sessionId][] = [
                'started_at' => $this->wallClock($started),
                'ended_at' => $this->wallClock($ended),
            ];
        }

        return $bySession;
    }

    /**
     * @return list<array{enrollment_id: string, started_at: string, ended_at: string, created_at: string}>
     */
    private function successfulSessionCreates(): array
    {
        $creates = [];
        foreach ($this->successfulLogs('tenant.admin.courses.learners.time.sessions.store') as $log) {
            $enrollmentId = $this->enrollmentIdFromPath((string) $log->path);
            $started = $this->metadataString($log, 'started_at');
            $ended = $this->metadataString($log, 'ended_at');
            if ($enrollmentId === null || $started === null || $ended === null) {
                continue;
            }
            $creates[] = [
                'enrollment_id' => $enrollmentId,
                'started_at' => $this->wallClock($started),
                'ended_at' => $this->wallClock($ended),
                'created_at' => (string) $log->created_at,
            ];
        }

        return $creates;
    }

    /**
     * @param  list<array{enrollment_id: string, started_at: string, ended_at: string, created_at: string}>  $creates
     * @return array{started_at: string, ended_at: string}|null
     */
    private function matchCreate(object $session, array $creates): ?array
    {
        $sessionCreated = Carbon::parse((string) $session->created_at);
        foreach ($creates as $create) {
            if ($create['enrollment_id'] !== (string) $session->enrollment_id) {
                continue;
            }
            $delta = abs($sessionCreated->getTimestamp() - Carbon::parse($create['created_at'])->getTimestamp());
            if ($delta <= 5) {
                return [
                    'started_at' => $create['started_at'],
                    'ended_at' => $create['ended_at'],
                ];
            }
        }

        return null;
    }

    /**
     * @return list<object>
     */
    private function successfulLogs(string $routeName): array
    {
        if (! Schema::hasTable('staff_audit_logs')) {
            return [];
        }

        return DB::table('staff_audit_logs')
            ->where('route_name', $routeName)
            ->where(function ($query): void {
                $query->whereNull('response_status')
                    ->orWhereBetween('response_status', [200, 399]);
            })
            ->orderBy('created_at')
            ->get()
            ->all();
    }

    private function wasAdminCreated(object $session): bool
    {
        if (! empty($session->created_by_user_id)) {
            return true;
        }

        return trim((string) ($session->user_agent ?? '')) === 'manual';
    }

    private function sessionIdFromPath(string $path): ?string
    {
        if (preg_match('#/time/sessions/([0-9a-fA-F-]{36})$#', $path, $matches) !== 1) {
            return null;
        }

        return strtolower($matches[1]);
    }

    private function enrollmentIdFromPath(string $path): ?string
    {
        if (preg_match('#/learners/([0-9a-fA-F-]{36})/#', $path, $matches) !== 1) {
            return null;
        }

        return strtolower($matches[1]);
    }

    private function metadataString(object $log, string $key): ?string
    {
        $metadata = $log->metadata ?? null;
        if (is_string($metadata)) {
            $decoded = json_decode($metadata, true);
            $metadata = is_array($decoded) ? $decoded : null;
        }
        if (! is_array($metadata) || ! isset($metadata[$key]) || ! is_scalar($metadata[$key])) {
            return null;
        }

        $value = trim((string) $metadata[$key]);

        return $value === '' ? null : $value;
    }

    private function wallClock(string $value): string
    {
        return Carbon::parse($value)->format('Y-m-d H:i:s');
    }

    private function sameWallClock(string $left, string $right): bool
    {
        return Carbon::parse($left)->format('Y-m-d H:i') === Carbon::parse($right)->format('Y-m-d H:i');
    }

    public function romeWallClockToUtc(string $value): string
    {
        return Carbon::parse($this->wallClock($value), 'Europe/Rome')->utc()->format('Y-m-d H:i:s');
    }
}
