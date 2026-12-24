<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Tenant\Course;
use App\Models\Tenant\Enrollment;
use App\Models\Tenant\User;
use App\Services\WatchTimeSessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class WatchTimeSessionAdminTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function admin_can_save_session_durations_with_seconds(): void
    {
        [$admin, $learner, $course, $enrollment] = $this->fixture('corso-prova-session-seconds');

        $sessionId = (new WatchTimeSessionService)->createManual(
            (string) $enrollment->id,
            (string) $learner->id,
            (string) $course->id,
            null,
            Carbon::parse('2026-12-17 14:27:10', 'Europe/Rome'),
            Carbon::parse('2026-12-17 15:35:40', 'Europe/Rome'),
            0,
            10 * 60 + 5,
            (string) $admin->id,
        );

        $this->actingAs($admin)
            ->get(route('tenant.admin.courses.learners.time', [$course, $enrollment]))
            ->assertOk()
            ->assertSee('17/12/2026 14:27:10')
            ->assertSee('00:10:05', false)
            ->assertSee('Totale tempo visto')
            ->assertSee('10m 5s')
            ->assertDontSee('Manuale')
            ->assertDontSee('sessioni manuali')
            ->assertSee('Sostituisci le sessioni già presenti');

        $admin->forceFill(['current_session_id' => null])->save();

        $this->actingAs($admin)
            ->put(route('tenant.admin.courses.learners.time.sessions.update', [$course, $enrollment, $sessionId]), [
                'started_at' => '2026-12-17T14:27:10',
                'ended_at' => '2026-12-17T15:35:40',
                'video_duration' => '00:00:00',
                'scorm_duration' => '00:24:12',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $row = DB::table('watch_time_sessions')->where('id', $sessionId)->first();

        $this->assertNotNull($row);
        $this->assertSame(24 * 60 + 12, (int) $row->scorm_seconds);
        $this->assertSame(
            '17/12/2026 14:27:10',
            Carbon::parse((string) $row->started_at)->timezone('Europe/Rome')->format('d/m/Y H:i:s'),
        );
        $this->assertSame(
            '17/12/2026 15:35:40',
            Carbon::parse((string) $row->ended_at)->timezone('Europe/Rome')->format('d/m/Y H:i:s'),
        );
    }

    #[Test]
    public function admin_can_replace_sessions_on_import(): void
    {
        [$admin, $learner, $course, $enrollment] = $this->fixture('corso-prova-session-replace');

        (new WatchTimeSessionService)->createManual(
            (string) $enrollment->id,
            (string) $learner->id,
            (string) $course->id,
            null,
            Carbon::parse('2026-12-16 09:00:00', 'Europe/Rome'),
            Carbon::parse('2026-12-16 10:00:00', 'Europe/Rome'),
            30 * 60,
            0,
            (string) $admin->id,
        );

        $csv = UploadedFile::fake()->createWithContent(
            'sessioni.csv',
            "inizio;fine;minuti_video;minuti_scorm\n"
            ."17/12/2026 14:27:10;17/12/2026 15:35:40;00:00:00;00:24:12\n",
        );

        $this->actingAs($admin)
            ->post(route('tenant.admin.courses.learners.time.sessions.import', [$course, $enrollment]), [
                'csv_file' => $csv,
                'replace_existing' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $rows = DB::table('watch_time_sessions')
            ->where('enrollment_id', $enrollment->id)
            ->where('course_id', $course->id)
            ->get();

        $this->assertCount(1, $rows);
        $this->assertSame(24 * 60 + 12, (int) $rows[0]->scorm_seconds);
    }

    /**
     * @return array{0: User, 1: User, 2: Course, 3: Enrollment}
     */
    private function fixture(string $slug): array
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'must_change_password' => false,
        ]);
        $learner = User::factory()->create([
            'role' => 'learner',
            'must_change_password' => false,
        ]);
        $course = Course::query()->create([
            'title' => 'Corso prova',
            'slug' => $slug,
            'status' => 'published',
        ]);
        $enrollment = Enrollment::query()->create([
            'user_id' => $learner->id,
            'course_id' => $course->id,
            'status' => 'active',
            'enrolled_at' => now(),
        ]);

        return [$admin, $learner, $course, $enrollment];
    }
}
