<?php

namespace Ekstremedia\LaravelYouTube\Transcript;

/**
 * The outcome of a yt-dlp process that actually ran to completion: what
 * it printed on stdout and stderr, and its exit code. A process that
 * could not be run at all (missing binary) is a distinct, thrown
 * YtDlpUnavailable instead - see YtDlpRunner::run().
 */
final readonly class YtDlpProcessResult
{
    public function __construct(
        public int $exitCode,
        public string $stdout,
        public string $stderr,
    ) {}

    public function successful(): bool
    {
        return $this->exitCode === 0;
    }
}
