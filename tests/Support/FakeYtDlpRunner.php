<?php

namespace Tests\Support;

use Ekstremedia\LaravelYouTube\Exceptions\Transcript\YtDlpUnavailable;
use Ekstremedia\LaravelYouTube\Transcript\YtDlpProcessResult;
use Ekstremedia\LaravelYouTube\Transcript\YtDlpRunner;

/**
 * A YtDlpRunner double: never spawns a process. Configured with either a
 * canned YtDlpProcessResult or a "binary is missing" failure, and
 * records the argv it was handed so tests can assert on it.
 */
final class FakeYtDlpRunner implements YtDlpRunner
{
    /** @var array<int, string>|null */
    public ?array $capturedArgv = null;

    public ?int $capturedTimeoutSeconds = null;

    private bool $unavailable = false;

    private function __construct(
        private readonly YtDlpProcessResult $result,
    ) {}

    public static function returning(YtDlpProcessResult $result): self
    {
        return new self($result);
    }

    public static function unavailable(): self
    {
        $fake = new self(new YtDlpProcessResult(-1, '', ''));
        $fake->unavailable = true;

        return $fake;
    }

    public function run(array $argv, int $timeoutSeconds): YtDlpProcessResult
    {
        $this->capturedArgv = $argv;
        $this->capturedTimeoutSeconds = $timeoutSeconds;

        if ($this->unavailable) {
            throw new YtDlpUnavailable('The yt-dlp binary could not be executed.');
        }

        return $this->result;
    }
}
