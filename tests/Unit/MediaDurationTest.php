<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\MediaDuration;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MediaDurationTest extends TestCase
{
    #[Test]
    public function parses_iso8601_durations(): void
    {
        $this->assertSame(3000, MediaDuration::parseDurationSeconds('PT50M'));
        $this->assertSame(4830, MediaDuration::parseDurationSeconds('PT1H20M30S'));
        $this->assertSame(90, MediaDuration::parseDurationSeconds('PT90S'));
        $this->assertSame(45, MediaDuration::parseDurationSeconds('PT44.6S'));
    }

    #[Test]
    public function parses_clock_durations(): void
    {
        $this->assertSame(3000, MediaDuration::parseDurationSeconds('00:50:00'));
        $this->assertSame(3000, MediaDuration::parseDurationSeconds('50:00'));
        $this->assertSame(4830, MediaDuration::parseDurationSeconds('1:20:30'));
        $this->assertSame(125, MediaDuration::parseDurationSeconds('02:05.500'));
    }

    #[Test]
    public function rejects_invalid_or_zero_durations(): void
    {
        $this->assertNull(MediaDuration::parseDurationSeconds(''));
        $this->assertNull(MediaDuration::parseDurationSeconds('abc'));
        $this->assertNull(MediaDuration::parseDurationSeconds('PT0S'));
        $this->assertNull(MediaDuration::parseDurationSeconds('00:00:00'));
    }

    #[Test]
    public function extracts_typical_learning_time_from_manifest_xml(): void
    {
        $xml = <<<'XML'
        <manifest xmlns:imsmd="http://www.imsglobal.org/xsd/imsmd_v1p2">
            <metadata>
                <imsmd:lom>
                    <imsmd:educational>
                        <imsmd:typicallearningtime>
                            <imsmd:datetime>00:50:00</imsmd:datetime>
                        </imsmd:typicallearningtime>
                    </imsmd:educational>
                </imsmd:lom>
            </metadata>
        </manifest>
        XML;

        $this->assertSame(3000, MediaDuration::scormManifestXmlSeconds($xml));
    }

    #[Test]
    public function extracts_duration_from_real_ispring_manifest_with_lom_prefix(): void
    {
        // Struttura reale degli export iSpring del corso "MOG 231" (SCORM 1.2, prefisso lom:).
        $xml = <<<'XML'
        <manifest identifier="FbIKeUxouP6jA" xmlns="http://www.imsproject.org/xsd/imscp_rootv1p1p2" xmlns:lom="http://www.imsglobal.org/xsd/imsmd_rootv1p2p1">
        <metadata>
        <schema>ADL SCORM</schema>
        <schemaversion>1.2</schemaversion>
        <lom:lom>
        <lom:educational>
        <lom:typicallearningtime>
        <lom:datetime>01:00:00</lom:datetime>
        </lom:typicallearningtime>
        </lom:educational>
        </lom:lom>
        </metadata>
        </manifest>
        XML;

        $this->assertSame(3600, MediaDuration::scormManifestXmlSeconds($xml));
    }

    #[Test]
    public function manifest_without_duration_returns_null(): void
    {
        $this->assertSame(null, MediaDuration::scormManifestXmlSeconds('<manifest></manifest>'));
    }

    #[Test]
    public function reads_ispring_slide_timeline_instead_of_the_manifest_default(): void
    {
        $pres = [
            's' => [
                ['i' => ['m' => ['s' => [['d' => 2]]], 'a' => []], 'e' => [['p' => 0.001, 'a' => 1.999]]],
                ['i' => ['m' => ['s' => [['d' => 2]]], 'a' => []], 'e' => [['p' => 0, 'a' => 2]]],
                ['d' => true, 'l' => 0, 'i' => ['m' => ['s' => [['d' => 2]]]], 'e' => []],
            ],
        ];
        $payload = base64_encode(gzcompress(json_encode($pres)));
        $html = '<html><!-- Created with iSpring --><script>var presInfo = "'.$payload.'";</script></html>';

        $this->assertSame(6, MediaDuration::iSpringHtmlSeconds($html));
    }

    #[Test]
    public function ispring_slide_duration_includes_narration_longer_than_the_step(): void
    {
        $pres = [
            's' => [
                ['i' => ['m' => ['s' => [['d' => 2]]], 'a' => [['d' => 45.2]]], 'e' => [['p' => 0, 'a' => 2]]],
            ],
        ];
        $payload = base64_encode(gzcompress(json_encode($pres)));
        $html = '<script>var presInfo = "'.$payload.'";</script>';

        $this->assertSame(45, MediaDuration::iSpringHtmlSeconds($html));
    }

    #[Test]
    public function html_without_ispring_payload_returns_null(): void
    {
        $this->assertNull(MediaDuration::iSpringHtmlSeconds('<html><h1>corso</h1></html>'));
    }

    #[Test]
    public function reads_slide_player_total_from_dati_corso(): void
    {
        $js = <<<'JS'
        window.CORSO = {
         "tempi": {
          "minimi": [19.9, 50.7],
          "totale": 3120.5
         },
         "slide": [
          {"audio": "s01.mp3", "durata": 18.58},
          {"audio": "s02.mp3", "durata": 47.42}
         ]
        };
        JS;

        $this->assertSame(3121, MediaDuration::slidePlayerJsSeconds($js));
    }

    #[Test]
    public function sums_slide_player_durata_when_total_is_missing(): void
    {
        $js = <<<'JS'
        window.CORSO = {
         "slide": [
          {"durata": 18.58},
          {"durata": 47.42}
         ]
        };
        JS;

        $this->assertSame(66, MediaDuration::slidePlayerJsSeconds($js));
    }

    #[Test]
    public function slide_player_without_duration_returns_null(): void
    {
        $this->assertNull(MediaDuration::slidePlayerJsSeconds('window.CORSO = { "titolo": "corso" };'));
        $this->assertNull(MediaDuration::slidePlayerJsSeconds(''));
    }

    #[Test]
    public function sums_hls_extinf_durations(): void
    {
        $playlist = <<<'M3U8'
        #EXTM3U
        #EXT-X-VERSION:3
        #EXT-X-TARGETDURATION:6
        #EXTINF:6.0,
        segment_000.ts
        #EXTINF:6.0,
        segment_001.ts
        #EXTINF:3.2,
        segment_002.ts
        #EXT-X-ENDLIST
        M3U8;

        $this->assertSame(15, MediaDuration::hlsPlaylistSeconds($playlist));
    }

    #[Test]
    public function master_hls_without_extinf_returns_null(): void
    {
        $master = <<<'M3U8'
        #EXTM3U
        #EXT-X-STREAM-INF:BANDWIDTH=800000
        stream.m3u8
        M3U8;

        $this->assertNull(MediaDuration::hlsPlaylistSeconds($master));
    }
}
