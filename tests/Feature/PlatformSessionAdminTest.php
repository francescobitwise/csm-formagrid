<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Tenant\Course;
use App\Models\Tenant\Enrollment;
use App\Models\Tenant\User;
use App\Services\PlatformSessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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
            ->assertSee('Aggiungi accesso')
            ->assertSee('Nuovo accesso')
            ->assertSee('Importa accessi da CSV')
            ->assertSee('create-platform-modal', false)
            ->assertSee('import-platform-modal', false)
            ->assertSee('Elimina tutti gli accessi')
            ->assertSee('Confronto tempi')
            ->assertSee('learner-time-chart', false)
            ->assertSee('Modifica date')
            ->assertSee('Permanenza piattaforma')
            ->assertSee('Sostituisci gli accessi già presenti');

        $admin->forceFill(['current_session_id' => null])->save();

        $this->actingAs($admin)
            ->put(route('tenant.admin.courses.learners.time.platform-sessions.update', [$course, $enrollment, $sessionId]), [
                'started_at' => '2026-12-17T14:27:10',
                'ended_at' => '2026-12-17T15:35:40',
                'permanence' => '00:24:12',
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

    #[Test]
    public function admin_can_import_platform_csv_and_delete_all_accesses(): void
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
            'slug' => 'corso-prova-platform-import',
            'status' => 'published',
        ]);
        $enrollment = Enrollment::query()->create([
            'user_id' => $learner->id,
            'course_id' => $course->id,
            'status' => 'active',
            'enrolled_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('tenant.admin.courses.learners.time.platform-sessions.template', [$course, $enrollment]))
            ->assertOk()
            ->assertHeader('content-disposition');

        $admin->forceFill(['current_session_id' => null])->save();

        $csv = UploadedFile::fake()->createWithContent(
            'accessi.csv',
            "ingresso;uscita;permanenza;ip\n"
            ."17/12/2026 14:27:10;17/12/2026 15:35:40;00:24:12;192.168.10.107\n",
        );

        $this->actingAs($admin)
            ->post(route('tenant.admin.courses.learners.time.platform-sessions.import', [$course, $enrollment]), [
                'csv_file' => $csv,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $row = DB::table('platform_sessions')->where('user_id', $learner->id)->first();
        $this->assertNotNull($row);
        $this->assertSame(24 * 60 + 12, (int) $row->total_seconds);
        $this->assertSame(
            '17/12/2026 14:27:10',
            Carbon::parse((string) $row->started_at)->timezone('Europe/Rome')->format('d/m/Y H:i:s'),
        );

        $admin->forceFill(['current_session_id' => null])->save();

        $this->actingAs($admin)
            ->delete(route('tenant.admin.courses.learners.time.platform-sessions.destroy-all', [$course, $enrollment]))
            ->assertRedirect();

        $this->assertSame(0, DB::table('platform_sessions')->where('user_id', $learner->id)->count());
    }

    #[Test]
    public function admin_can_replace_platform_accesses_on_import(): void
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
            'slug' => 'corso-prova-platform-replace',
            'status' => 'published',
        ]);
        $enrollment = Enrollment::query()->create([
            'user_id' => $learner->id,
            'course_id' => $course->id,
            'status' => 'active',
            'enrolled_at' => now(),
        ]);

        (new PlatformSessionService)->createManual(
            (string) $learner->id,
            Carbon::parse('2026-12-16 09:00:00', 'Europe/Rome'),
            Carbon::parse('2026-12-16 10:00:00', 'Europe/Rome'),
            30 * 60,
            '192.168.10.10',
        );

        $csv = UploadedFile::fake()->createWithContent(
            'accessi.csv',
            "ingresso;uscita;permanenza;ip\n"
            ."17/12/2026 14:27:10;17/12/2026 15:35:40;00:24:12;192.168.10.107\n",
        );

        $this->actingAs($admin)
            ->post(route('tenant.admin.courses.learners.time.platform-sessions.import', [$course, $enrollment]), [
                'csv_file' => $csv,
                'replace_existing' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $rows = DB::table('platform_sessions')->where('user_id', $learner->id)->get();
        $this->assertCount(1, $rows);
        $this->assertSame(24 * 60 + 12, (int) $rows[0]->total_seconds);
        $this->assertSame('192.168.10.107', $rows[0]->ip_address);
    }
}
