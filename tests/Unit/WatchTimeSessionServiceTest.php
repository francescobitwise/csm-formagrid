<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Tenant\Course;
use App\Models\Tenant\Enrollment;
use App\Models\Tenant\User;
use App\Services\WatchTimeSessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class WatchTimeSessionServiceTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function manual_sessions_store_rome_times_as_utc(): void
    {
        [$enrollment, $course] = $this->enrollmentFixture();
        $service = new WatchTimeSessionService;

        $id = $service->createManual(
            (string) $enrollment->id,
            (string) $enrollment->user_id,
            (string) $course->id,
            null,
            Carbon::parse('2026-12-17 14:27:00', 'Europe/Rome'),
            Carbon::parse('2026-12-17 15:35:00', 'Europe/Rome'),
            0,
            24 * 60,
            (string) $enrollment->user_id,
        );

        $row = DB::table('watch_time_sessions')->where('id', $id)->first();

        $this->assertNotNull($row);
        $this->assertSame('2026-12-17 13:27:00', Carbon::parse((string) $row->started_at)->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-17 14:35:00', Carbon::parse((string) $row->ended_at)->format('Y-m-d H:i:s'));
        $this->assertSame(
            '17/12/2026 14:27',
            Carbon::parse((string) $row->started_at)->timezone('Europe/Rome')->format('d/m/Y H:i'),
        );
    }

    #[Test]
    public function updating_only_scorm_minutes_keeps_the_same_rome_interval(): void
    {
        [$enrollment, $course] = $this->enrollmentFixture();
        $service = new WatchTimeSessionService;

        $id = $service->createManual(
            (string) $enrollment->id,
            (string) $enrollment->user_id,
            (string) $course->id,
            null,
            Carbon::parse('2026-12-17 14:27:00', 'Europe/Rome'),
            Carbon::parse('2026-12-17 15:35:00', 'Europe/Rome'),
            0,
            10 * 60,
            (string) $enrollment->user_id,
        );

        $service->updateManual(
            $id,
            (string) $enrollment->id,
            (string) $course->id,
            null,
            Carbon::parse('2026-12-17 14:27:00', 'Europe/Rome'),
            Carbon::parse('2026-12-17 15:35:00', 'Europe/Rome'),
            0,
            24 * 60,
            (string) $enrollment->user_id,
        );

        $row = DB::table('watch_time_sessions')->where('id', $id)->first();

        $this->assertNotNull($row);
        $this->assertSame(
            '17/12/2026 14:27',
            Carbon::parse((string) $row->started_at)->timezone('Europe/Rome')->format('d/m/Y H:i'),
        );
        $this->assertSame(
            '17/12/2026 15:35',
            Carbon::parse((string) $row->ended_at)->timezone('Europe/Rome')->format('d/m/Y H:i'),
        );
        $this->assertSame(24 * 60, (int) $row->scorm_seconds);
    }

    /**
     * @return array{0: Enrollment, 1: Course}
     */
    private function enrollmentFixture(): array
    {
        $user = User::factory()->create();
        $course = Course::query()->create([
            'title' => 'Corso prova',
            'slug' => 'corso-prova-'.uniqid(),
            'status' => 'published',
        ]);
        $enrollment = Enrollment::query()->create([
            'user_id' => $user->id,
            'course_id' => $course->id,
            'status' => 'active',
            'enrolled_at' => now(),
        ]);

        return [$enrollment, $course];
    }
}
