<?php

namespace App\Services;

/**
 * Exact rational frame-rate and non-drop-frame timecode conversion service.
 * Never uses binary floating point for authoritative frame/time math.
 */
class TimecodeService
{
    /** @var array<string, array{num:int, den:int}> */
    public const SUPPORTED_RATES = [
        '23.976' => ['num' => 24000, 'den' => 1001],
        '24' => ['num' => 24, 'den' => 1],
        '25' => ['num' => 25, 'den' => 1],
        '29.97' => ['num' => 30000, 'den' => 1001],
        '30' => ['num' => 30, 'den' => 1],
        '50' => ['num' => 50, 'den' => 1],
        '59.94' => ['num' => 60000, 'den' => 1001],
        '60' => ['num' => 60, 'den' => 1],
    ];

    public static function parseTimecodeToFrames(string $tc, int $fpsNum, int $fpsDen): int
    {
        $raw = trim($tc);
        if (str_contains($raw, ';')) {
            throw new \InvalidArgumentException('Drop-frame timecode (;) is not supported in Phase 12.');
        }
        if (! preg_match('/^(\d{2}):([0-5]\d):([0-5]\d):(\d{2})$/', $raw, $m)) {
            throw new \InvalidArgumentException("Invalid non-drop-frame timecode: {$raw}");
        }
        $fpsNominal = (int) round($fpsNum / $fpsDen);
        $frames = (int) $m[4];
        if ($frames < 0 || $frames >= $fpsNominal) {
            throw new \InvalidArgumentException("Frame component {$frames} out of range for {$fpsNominal} fps nominal.");
        }
        $totalSeconds = ((int) $m[1] * 3600) + ((int) $m[2] * 60) + (int) $m[3];

        return ($totalSeconds * $fpsNominal) + $frames;
    }

    public static function framesToTimecode(int $frameIndex, int $fpsNum, int $fpsDen): string
    {
        if ($frameIndex < 0) {
            throw new \InvalidArgumentException('Frame index must be non-negative.');
        }
        $fpsNominal = (int) round($fpsNum / $fpsDen);
        $ff = $frameIndex % $fpsNominal;
        $totalSeconds = intdiv($frameIndex, $fpsNominal);
        $ss = $totalSeconds % 60;
        $totalMinutes = intdiv($totalSeconds, 60);
        $mm = $totalMinutes % 60;
        $hh = intdiv($totalMinutes, 60);

        return sprintf('%02d:%02d:%02d:%02d', $hh, $mm, $ss, $ff);
    }

    /**
     * Exact rational conversion: seconds = frame * fpsDen / fpsNum.
     * Returned as decimal string via bcmath (no float coercion).
     */
    public static function framesToSecondsExact(int $frameIndex, int $fpsNum, int $fpsDen, int $scale = 3): string
    {
        if ($frameIndex < 0 || $fpsNum <= 0 || $fpsDen <= 0) {
            throw new \InvalidArgumentException('Invalid rational frame rate or frame index.');
        }
        $numerator = bcmul((string) $frameIndex, (string) $fpsDen, 0);

        return bcdiv($numerator, (string) $fpsNum, $scale);
    }

    public static function isSafeReferenceUrl(?string $url): bool
    {
        if ($url === null || trim($url) === '') {
            return true;
        }
        $scheme = strtolower((string) parse_url(trim($url), PHP_URL_SCHEME));

        return in_array($scheme, ['https', 'http'], true);
    }
}
