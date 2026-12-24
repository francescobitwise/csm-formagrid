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
    public function it_parses_platform_csv_with_hh_mm_ss_permanence(): void
    {
        $path = $this->csv("\xEF\xBB\xBF"."ingresso;uscita;permanenza;ip;user_agent\n"
            ."28/03/2026 09:00;28/03/2026 10:30;01:30:00;192.0.2.10;\n"
            ."28/03/2026 14:00;28/03/2026 15:00;00:48:12;;Chrome\n"
            ."28/03/2026 18:00;28/03/2026 17:00;00:10:00;;\n"
            ."28/03/2026 11:00;28/03/2026 12:00;45.5;;\n");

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
        $this->assertStringContainsString('hh:mm:ss', $parsed['errors'][1]);
    }

    #[Test]
    public function it_rejects_split_minutes_and_seconds_columns(): void
    {
        $path = $this->csv("ingresso;uscita;minuti_permanenza;secondi_permanenza\n"
            ."07/12/2099 09:00:00;07/12/2099 11:54:37;174;37\n");

        $parsed = $this->service->parse($path);

        $this->assertSame([], $parsed['rows']);
        $this->assertStringContainsString('permanenza', $parsed['errors'][0]);
    }

    private function csv(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'pts');
        file_put_contents($path, $contents);

        return $path;
    }
}
