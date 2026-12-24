<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\LearnerTimeChart;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LearnerTimeChartTest extends TestCase
{
    #[Test]
    public function it_groups_session_and_platform_time_by_rome_day(): void
    {
        $chart = LearnerTimeChart::from(
            [
                (object) [
                    'started_at' => '2026-12-07 08:00:00',
                    'ended_at' => '2026-12-07 09:07:14',
                    'total_seconds' => 4034,
                ],
                (object) [
                    'started_at' => '2026-12-14 10:10:26',
                    'ended_at' => '2026-12-14 11:03:52',
                    'total_seconds' => 3206,
                ],
            ],
            [
                (object) [
                    'started_at' => '2026-12-07 08:00:00',
                    'ended_at' => '2026-12-07 10:54:37',
                    'total_seconds' => 10477,
                ],
            ],
        );

        $this->assertSame(7240, $chart['session_seconds']);
        $this->assertSame(10477, $chart['platform_seconds']);
        $this->assertSame(['07/12', '14/12'], $chart['labels']);
        $this->assertSame([4034, 3206], $chart['session_seconds_by_day']);
        $this->assertSame([10477, 0], $chart['platform_seconds_by_day']);
        $this->assertSame('2026-12-07', $chart['days'][0]['date']);
    }

    #[Test]
    public function it_counts_an_overnight_session_on_the_rome_start_day(): void
    {
        $chart = LearnerTimeChart::from(
            [
                (object) [
                    'started_at' => '2026-12-07 22:30:00',
                    'ended_at' => '2026-12-07 23:30:00',
                    'total_seconds' => 3600,
                ],
            ],
            [],
        );

        $this->assertCount(1, $chart['days']);
        $this->assertSame('2026-12-07', $chart['days'][0]['date']);
        $this->assertSame(3600, $chart['days'][0]['session_seconds']);
    }
}
