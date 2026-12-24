<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\CsvDuration;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CsvDurationTest extends TestCase
{
    #[Test]
    public function it_reads_clock_and_decimal_minute_durations(): void
    {
        $this->assertSame(0, CsvDuration::toSeconds(''));
        $this->assertSame(90 * 60, CsvDuration::toSeconds('90'));
        $this->assertSame((int) round(70.5 * 60), CsvDuration::toSeconds('70,5'));
        $this->assertSame(67 * 60 + 14, CsvDuration::toSeconds('01:07:14'));
        $this->assertSame(2 * 3600 + 54 * 60 + 37, CsvDuration::toSeconds('02:54:37'));
        $this->assertNull(CsvDuration::toSeconds('01:07'));
        $this->assertNull(CsvDuration::toSeconds('01:60:00'));
        $this->assertNull(CsvDuration::toSeconds('2h 54min 37s'));
    }

    #[Test]
    public function clock_parser_accepts_only_hh_mm_ss(): void
    {
        $this->assertSame(0, CsvDuration::clockToSeconds(''));
        $this->assertSame(67 * 60 + 14, CsvDuration::clockToSeconds('01:07:14'));
        $this->assertSame('01:07:14', CsvDuration::formatClock(67 * 60 + 14));
        $this->assertNull(CsvDuration::clockToSeconds('90'));
        $this->assertNull(CsvDuration::clockToSeconds('1,5'));
        $this->assertNull(CsvDuration::clockToSeconds('01:07'));
    }
}
