<?php

namespace App\Services\Screenplays;

class FountainParserService
{
    public const MAX_BYTES = 524_288; // 512 KB

    public const MAX_LINES = 15_000;

    public const MAX_SCENES = 400;

    /**
     * Parse plain-text or Fountain screenplay subset deterministically.
     * Preserves original text without silently deleting non-standard lines.
     *
     * @return array{
     *   scenes: array<int, array{
     *     scene_number: string,
     *     heading: string,
     *     int_ext: string,
     *     story_location: string,
     *     time_of_day: string,
     *     script_text: string,
     *     sort_order: int
     *   }>,
     *   warnings: array<int, string>,
     *   line_count: int
     * }
     */
    public function parse(string $rawText, string $format = 'fountain'): array
    {
        if (strlen($rawText) > self::MAX_BYTES) {
            abort(422, 'Screenplay text exceeds maximum allowed size (512 KB).');
        }

        if (! mb_check_encoding($rawText, 'UTF-8')) {
            abort(422, 'Screenplay text must be valid UTF-8.');
        }

        // Strip optional UTF-8 BOM so a leading scene heading is parsed accurately
        if (str_starts_with($rawText, "\xEF\xBB\xBF")) {
            $rawText = substr($rawText, 3);
        }

        $normalized = str_replace(["\r\n", "\r"], "\n", $rawText);
        $lines = explode("\n", $normalized);
        $lineCount = count($lines);

        if ($lineCount > self::MAX_LINES) {
            abort(422, 'Screenplay text exceeds maximum line limit (15,000 lines).');
        }

        $scenes = [];
        $warnings = [];
        $seenHeadings = [];
        $current = null;
        $autoNumber = 1;
        $sortOrder = 1000;

        $flush = function () use (&$current, &$scenes, &$sortOrder): void {
            if ($current === null) {
                return;
            }
            $current['script_text'] = trim(implode("\n", $current['lines']));
            unset($current['lines']);
            $current['sort_order'] = $sortOrder;
            $sortOrder += 1000;
            $scenes[] = $current;
            $current = null;
        };

        $standardHeading = '/^(?:INT\.\/EXT\.|EXT\.\/INT\.|INT\/EXT|EXT\/INT|INT\.|EXT\.|I\/E\.?)\s+(.+)$/iu';

        foreach ($lines as $idx => $line) {
            $trimmed = trim($line);
            $isForced = $format === 'fountain' && str_starts_with($trimmed, '.') && strlen($trimmed) > 1 && ! str_starts_with($trimmed, '..');
            $isHeading = $isForced || ($trimmed !== '' && preg_match($standardHeading, $trimmed) === 1);

            if ($isHeading) {
                if (count($scenes) >= self::MAX_SCENES) {
                    abort(422, 'Screenplay exceeds maximum scene limit (400 scenes).');
                }

                $flush();

                $headingText = $isForced ? trim(substr($trimmed, 1)) : $trimmed;
                $sceneNumber = (string) $autoNumber;

                // Explicit Fountain scene number e.g. #12A#
                if (preg_match('/#([A-Za-z0-9\-_.]+)#\s*$/', $headingText, $nm) === 1) {
                    $sceneNumber = $nm[1];
                    $headingText = trim(preg_replace('/#[A-Za-z0-9\-_.]+#\s*$/', '', $headingText));
                }

                $autoNumber++;

                $headingKey = mb_strtolower($headingText);
                if (isset($seenHeadings[$headingKey])) {
                    $warnings[] = sprintf('Line %d: Duplicate scene heading "%s".', $idx + 1, $headingText);
                }
                $seenHeadings[$headingKey] = true;

                [$intExt, $storyLocation, $timeOfDay] = $this->classifyHeading($headingText);

                $current = [
                    'scene_number' => $sceneNumber,
                    'heading' => $headingText,
                    'int_ext' => $intExt,
                    'story_location' => $storyLocation,
                    'time_of_day' => $timeOfDay,
                    'lines' => [],
                ];

                continue;
            }

            if ($current === null) {
                if ($trimmed !== '') {
                    // Preserve leading content inside an implicit Scene 1 rather than silently dropping it
                    $current = [
                        'scene_number' => (string) $autoNumber++,
                        'heading' => 'OPENING / UNHEADED',
                        'int_ext' => 'other',
                        'story_location' => '',
                        'time_of_day' => 'other',
                        'lines' => [$line],
                    ];
                    $warnings[] = sprintf('Line %d: Content found before first scene heading; preserved under OPENING / UNHEADED.', $idx + 1);
                }
            } else {
                $current['lines'][] = $line;
            }
        }

        $flush();

        if (empty($scenes)) {
            $warnings[] = 'No scenes detected in screenplay text.';
        }

        return [
            'scenes' => $scenes,
            'warnings' => $warnings,
            'line_count' => $lineCount,
        ];
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function classifyHeading(string $heading): array
    {
        $upper = mb_strtoupper($heading);
        $intExt = 'other';
        $rest = $heading;

        if (preg_match('/^(INT\.\/EXT\.|INT\/EXT|I\/E\.?)\s+(.*)$/iu', $heading, $m) === 1) {
            $intExt = 'int_ext';
            $rest = $m[2];
        } elseif (preg_match('/^(EXT\.\/INT\.|EXT\/INT)\s+(.*)$/iu', $heading, $m) === 1) {
            $intExt = 'ext_int';
            $rest = $m[2];
        } elseif (preg_match('/^INT\.\s+(.*)$/iu', $heading, $m) === 1) {
            $intExt = 'int';
            $rest = $m[1];
        } elseif (preg_match('/^EXT\.\s+(.*)$/iu', $heading, $m) === 1) {
            $intExt = 'ext';
            $rest = $m[1];
        }

        $storyLocation = trim($rest);
        $timeOfDay = 'other';

        $parts = preg_split('/\s+-\s+/', $rest);
        if (is_array($parts) && count($parts) >= 2) {
            $todRaw = mb_strtolower(trim((string) end($parts)));
            array_pop($parts);
            $storyLocation = trim(implode(' - ', $parts));

            $timeOfDay = match (true) {
                str_contains($todRaw, 'day'), str_contains($todRaw, 'siang') => 'day',
                str_contains($todRaw, 'night'), str_contains($todRaw, 'malam') => 'night',
                str_contains($todRaw, 'dawn'), str_contains($todRaw, 'fajar'), str_contains($todRaw, 'subuh') => 'dawn',
                str_contains($todRaw, 'dusk'), str_contains($todRaw, 'senja') => 'dusk',
                str_contains($todRaw, 'morning'), str_contains($todRaw, 'pagi') => 'morning',
                str_contains($todRaw, 'afternoon'), str_contains($todRaw, 'sore') => 'afternoon',
                str_contains($todRaw, 'evening') => 'evening',
                str_contains($todRaw, 'continuous'), str_contains($todRaw, 'bersambung') => 'continuous',
                str_contains($todRaw, 'later'), str_contains($todRaw, 'kemudian') => 'later',
                default => 'other',
            };
        }

        return [$intExt, $storyLocation !== '' ? $storyLocation : $upper, $timeOfDay];
    }
}
