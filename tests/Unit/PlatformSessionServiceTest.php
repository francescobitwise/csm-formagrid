<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Tenant\User;
use App\Services\PlatformSessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PlatformSessionServiceTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function manual_platform_sessions_store_rome_times_as_utc(): void
    {
        $user = User::factory()->create();
        $service = new PlatformSessionService;

        $id = $service->createManual(
            (string) $user->id,
            Carbon::parse('2026-12-17 14:27:10', 'Europe/Rome'),
            Carbon::parse('2026-12-17 15:35:40', 'Europe/Rome'),
            24 * 60 + 12,
            '192.168.10.107',
        );

        $row = DB::table('platform_sessions')->where('id', $id)->first();

        $this->assertNotNull($row);
        $this->assertSame('2026-12-17 13:27:10', Carbon::parse((string) $row->started_at)->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-17 14:35:40', Carbon::parse((string) $row->ended_at)->format('Y-m-d H:i:s'));
        $this->assertSame(24 * 60 + 12, (int) $row->total_seconds);
        $this->assertSame('192.168.10.107', $row->ip_address);
        $this->assertSame(
            '17/12/2026 14:27:10',
            Carbon::parse((string) $row->started_at)->timezone('Europe/Rome')->format('d/m/Y H:i:s'),
        );
    }

    #[Test]
    public function updating_permanence_keeps_the_same_rome_interval(): void
    {
        $user = User::factory()->create();
        $service = new PlatformSessionService;

        $id = $service->createManual(
            (string) $user->id,
            Carbon::parse('2026-12-17 14:27:10', 'Europe/Rome'),
            Carbon::parse('2026-12-17 15:35:40', 'Europe/Rome'),
            10 * 60,
            null,
        );

        $updated = $service->updateManual(
            $id,
            (string) $user->id,
            Carbon::parse('2026-12-17 14:27:10', 'Europe/Rome'),
            Carbon::parse('2026-12-17 15:35:40', 'Europe/Rome'),
            24 * 60 + 12,
            '192.168.10.107',
        );

        $row = DB::table('platform_sessions')->where('id', $id)->first();

        $this->assertTrue($updated);
        $this->assertNotNull($row);
        $this->assertSame(
            '17/12/2026 14:27:10',
            Carbon::parse((string) $row->started_at)->timezone('Europe/Rome')->format('d/m/Y H:i:s'),
        );
        $this->assertSame(24 * 60 + 12, (int) $row->total_seconds);
        $this->assertTrue($service->deleteManual($id, (string) $user->id));
        $this->assertNull(DB::table('platform_sessions')->where('id', $id)->first());
    }
}
