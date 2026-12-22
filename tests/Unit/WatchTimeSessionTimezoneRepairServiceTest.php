<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Tenant\Course;
use App\Models\Tenant\Enrollment;
use App\Models\Tenant\StaffAuditLog;
use App\Models\Tenant\User;
use App\Services\WatchTimeSessionTimezoneRepairService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class WatchTimeSessionTimezoneRepairServiceTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_restores_the_rome_interval_submitted_on_the_first_edit(): void
    {
        [$enrollment, $course, $admin] = $this->fixture();
        $sessionId = (string) Str::uuid();

        DB::table('watch_time_sessions')->insert([
            'id' => $sessionId,
            'enrollment_id' => $enrollment->id,
            'user_id' => $enrollment->user_id,
            'course_id' => $course->id,
            'started_at' => '2026-12-17 14:27:00',
            'ended_at' => '2026-12-17 15:35:00',
            'video_seconds' => 0,
            'scorm_seconds' => 24 * 60,
            'total_seconds' => 24 * 60,
            'user_agent' => 'Mozilla/5.0',
            'created_by_user_id' => null,
            'updated_by_user_id' => $admin->id,
            'created_at' => '2026-12-17 13:27:00',
            'updated_at' => '2026-12-22 09:00:00',
        ]);

        StaffAuditLog::query()->create([
            'user_id' => $admin->id,
            'route_name' => 'tenant.admin.courses.learners.time.sessions.update',
            'http_method' => 'PUT',
            'path' => 'admin/courses/'.$course->slug.'/learners/'.$enrollment->id.'/time/sessions/'.$sessionId,
            'response_status' => 302,
            'metadata' => [
                'started_at' => '2026-12-17T14:27',
                'ended_at' => '2026-12-17T15:35',
                'scorm_minutes' => '24',
            ],
            'created_at' => '2026-12-22 09:00:00',
        ]);

        $result = (new WatchTimeSessionTimezoneRepairService)->repair();

        $row = DB::table('watch_time_sessions')->where('id', $sessionId)->first();

        $this->assertSame(1, $result['sessions']);
        $this->assertNotNull($row);
        $this->assertSame('2026-12-17 13:27:00', Carbon::parse((string) $row->started_at)->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-17 14:35:00', Carbon::parse((string) $row->ended_at)->format('Y-m-d H:i:s'));
        $this->assertSame(
            '17/12/2026 14:27',
            Carbon::parse((string) $row->started_at)->timezone('Europe/Rome')->format('d/m/Y H:i'),
        );
    }

    #[Test]
    public function it_leaves_automatic_sessions_untouched(): void
    {
        [$enrollment, $course] = $this->fixture();
        $sessionId = (string) Str::uuid();

        DB::table('watch_time_sessions')->insert([
            'id' => $sessionId,
            'enrollment_id' => $enrollment->id,
            'user_id' => $enrollment->user_id,
            'course_id' => $course->id,
            'started_at' => '2026-12-17 13:27:00',
            'ended_at' => '2026-12-17 14:35:00',
            'video_seconds' => 0,
            'scorm_seconds' => 24 * 60,
            'total_seconds' => 24 * 60,
            'user_agent' => 'Mozilla/5.0',
            'created_at' => '2026-12-17 13:27:00',
            'updated_at' => '2026-12-17 14:35:00',
        ]);

        $result = (new WatchTimeSessionTimezoneRepairService)->repair();
        $row = DB::table('watch_time_sessions')->where('id', $sessionId)->first();

        $this->assertSame(0, $result['sessions']);
        $this->assertSame('2026-12-17 13:27:00', Carbon::parse((string) $row->started_at)->format('Y-m-d H:i:s'));
    }

    /**
     * @return array{0: Enrollment, 1: Course, 2: User}
     */
    private function fixture(): array
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $learner = User::factory()->create();
        $course = Course::query()->create([
            'title' => 'Corso prova',
            'slug' => 'corso-prova-'.uniqid(),
            'status' => 'published',
        ]);
        $enrollment = Enrollment::query()->create([
            'user_id' => $learner->id,
            'course_id' => $course->id,
            'status' => 'active',
            'enrolled_at' => now(),
        ]);

        return [$enrollment, $course, $admin];
    }
}
