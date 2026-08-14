<?php

namespace Ekstremedia\LaravelYouTube\Transcript;

/**
 * A single caption cue: a span of time and the text spoken during it.
 */
final readonly class Cue
{
    public function __construct(
        public int $startMs,
        public int $durationMs,
        public string $text,
    ) {}

    /**
     * Cue end time in milliseconds.
     */
    public function endMs(): int
    {
        return $this->startMs + $this->durationMs;
    }
}
