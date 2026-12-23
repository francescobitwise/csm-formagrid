<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\PlatformSessionImportService;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PlatformSessionImportServiceTest extends TestCase
{
    private PlatformSessionImportService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new PlatformSessionImportService;
    }

    #[Test]
    public function it_parses_italian_platform_csv_with_minutes_and_seconds(): void
    {
        $path = $this->csv("\xEF\xBB\xBF"."ingresso;uscita;minuti_permanenza;secondi_permanenza;ip;user_agent\n"
            ."28/03/2026 09:00;28/03/2026 10:30;90;0;192.0.2.10;\n"
            ."28/03/2026 14:00;28/03/2026 15:00;48;12;;Chrome\n"
            ."28/03/2026 18:00;28/03/2026 17:00;10;0;;\n"
            ."28/03/2026 11:00;28/03/2026 12:00;5;70;;\n");

        $parsed = $this->service->parse($path);

        $this->assertCount(2, $parsed['rows']);
        $this->assertSame(90 * 60, $parsed['rows'][0]['total_seconds']);
        $this->assertSame(48 * 60 + 12, $parsed['rows'][1]['total_seconds']);
        $this->assertSame('192.0.2.10', $parsed['rows'][0]['ip_address']);
        $this->assertSame('Chrome', $parsed['rows'][1]['user_agent']);
        $this->assertSame('2026-03-28 09:00', $parsed['rows'][0]['started_at']->format('Y-m-d H:i'));
        $this->assertSame('Europe/Rome', $parsed['rows'][0]['started_at']->timezoneName);
        $this->assertCount(2, $parsed['errors']);
        $this->assertStringContainsString('precedente', $parsed['errors'][0]);
        $this->assertStringContainsString('permanenza', $parsed['errors'][1]);
    }

    #[Test]
    public function it_accepts_hh_mm_ss_permanence(): void
    {
        $path = $this->csv("ingresso;uscita;permanenza\n"
            ."07/12/2099 09:00:00;07/12/2099 11:54:37;02:54:37\n"
            ."07/12/2099 14:58:31;07/12/2099 16:07:40;01:09:09\n");

        $parsed = $this->service->parse($path);

        $this->assertCount(2, $parsed['rows']);
        $this->assertSame([], $parsed['errors']);
        $this->assertSame(2 * 3600 + 54 * 60 + 37, $parsed['rows'][0]['total_seconds']);
        $this->assertSame(69 * 60 + 9, $parsed['rows'][1]['total_seconds']);
    }

    #[Test]
    public function it_accepts_a_single_permanenza_column_in_minutes(): void
    {
        $path = $this->csv("inizio,fine,permanenza\n"
            ."2026-04-01 08:15,2026-04-01 09:00,45.5\n");

        $parsed = $this->service->parse($path);

        $this->assertCount(1, $parsed['rows']);
        $this->assertSame([], $parsed['errors']);
        $this->assertSame((int) round(45.5 * 60), $parsed['rows'][0]['total_seconds']);
    }

    private function csv(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'pts');
        file_put_contents($path, $contents);

        return $path;
    }
}
