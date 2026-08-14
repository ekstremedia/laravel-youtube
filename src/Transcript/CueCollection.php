<?php

namespace Ekstremedia\LaravelYouTube\Transcript;

/**
 * An ordered set of caption cues, with the various export formats
 * a transcript needs to be rendered as.
 */
final readonly class CueCollection
{
    /**
     * @param  array<int, Cue>  $cues
     */
    public function __construct(
        public array $cues,
    ) {}

    /**
     * All cue text joined with a single space, with any newline inside
     * a cue's own text collapsed to a space too.
     */
    public function toPlainText(): string
    {
        return implode(' ', array_map(
            fn (Cue $cue): string => str_replace("\n", ' ', $cue->text),
            $this->cues,
        ));
    }

    /**
     * SubRip (.srt) format: sequence number, "HH:MM:SS,mmm --> HH:MM:SS,mmm",
     * the cue text, then a blank line.
     */
    public function toSrt(): string
    {
        $lines = [];

        foreach ($this->cues as $index => $cue) {
            $lines[] = (string) ($index + 1);
            $lines[] = self::formatTimestamp($cue->startMs, ',') . ' --> ' . self::formatTimestamp($cue->endMs(), ',');
            $lines[] = $cue->text;
            $lines[] = '';
        }

        return rtrim(implode("\n", $lines)) . "\n";
    }

    /**
     * WebVTT (.vtt) format: a "WEBVTT" header followed by cues using
     * "HH:MM:SS.mmm --> HH:MM:SS.mmm" timing lines.
     */
    public function toVtt(): string
    {
        $lines = ['WEBVTT', ''];

        foreach ($this->cues as $cue) {
            $lines[] = self::formatTimestamp($cue->startMs, '.') . ' --> ' . self::formatTimestamp($cue->endMs(), '.');
            $lines[] = $cue->text;
            $lines[] = '';
        }

        return rtrim(implode("\n", $lines)) . "\n";
    }

    /**
     * @return array<int, array{start_ms: int, duration_ms: int, text: string}>
     */
    public function toArray(): array
    {
        return array_map(
            fn (Cue $cue): array => [
                'start_ms' => $cue->startMs,
                'duration_ms' => $cue->durationMs,
                'text' => $cue->text,
            ],
            $this->cues,
        );
    }

    /**
     * Word count of the plain-text transcript.
     */
    public function wordCount(): int
    {
        $text = trim($this->toPlainText());

        if ($text === '') {
            return 0;
        }

        return count(preg_split('/\s+/u', $text) ?: []);
    }

    /**
     * Character count of the plain-text transcript.
     */
    public function characterCount(): int
    {
        return mb_strlen($this->toPlainText());
    }

    /**
     * Format milliseconds as "HH:MM:SS<separator>mmm".
     */
    private static function formatTimestamp(int $ms, string $separator): string
    {
        $ms = max(0, $ms);

        $hours = intdiv($ms, 3_600_000);
        $minutes = intdiv($ms % 3_600_000, 60_000);
        $seconds = intdiv($ms % 60_000, 1000);
        $millis = $ms % 1000;

        return sprintf('%02d:%02d:%02d%s%03d', $hours, $minutes, $seconds, $separator, $millis);
    }
}
