<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Tenant\Course;
use App\Models\Tenant\Enrollment;
use App\Models\Tenant\User;
use App\Services\PlatformSessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PlatformSessionAdminTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function admin_can_update_platform_permanence_without_shifting_rome_times(): void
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
            'slug' => 'corso-prova-platform',
            'status' => 'published',
        ]);
        $enrollment = Enrollment::query()->create([
            'user_id' => $learner->id,
            'course_id' => $course->id,
            'status' => 'active',
            'enrolled_at' => now(),
        ]);

        $sessionId = (new PlatformSessionService)->createManual(
            (string) $learner->id,
            Carbon::parse('2026-12-17 14:27:10', 'Europe/Rome'),
            Carbon::parse('2026-12-17 15:35:40', 'Europe/Rome'),
            10 * 60,
            '192.168.10.107',
        );

        $this->actingAs($admin)
            ->get(route('tenant.admin.courses.learners.time', [$course, $enrollment]))
            ->assertOk()
            ->assertSee('Modifica accesso in piattaforma', false)
            ->assertSee('Aggiungi accesso');

        $admin->forceFill(['current_session_id' => null])->save();

        $this->actingAs($admin)
            ->put(route('tenant.admin.courses.learners.time.platform-sessions.update', [$course, $enrollment, $sessionId]), [
                'started_at' => '2026-12-17T14:27:10',
                'ended_at' => '2026-12-17T15:35:40',
                'permanence_minutes' => 24,
                'permanence_seconds' => 12,
                'ip_address' => '192.168.10.107',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $row = DB::table('platform_sessions')->where('id', $sessionId)->first();

        $this->assertNotNull($row);
        $this->assertSame(24 * 60 + 12, (int) $row->total_seconds);
        $this->assertSame(
            '17/12/2026 14:27:10',
            Carbon::parse((string) $row->started_at)->timezone('Europe/Rome')->format('d/m/Y H:i:s'),
        );
        $this->assertSame(
            '17/12/2026 15:35:40',
            Carbon::parse((string) $row->ended_at)->timezone('Europe/Rome')->format('d/m/Y H:i:s'),
        );
    }
}
