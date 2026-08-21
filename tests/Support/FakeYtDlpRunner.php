<?php

namespace Tests\Support;

use Ekstremedia\LaravelYouTube\Exceptions\Transcript\YtDlpUnavailable;
use Ekstremedia\LaravelYouTube\Transcript\YtDlpProcessResult;
use Ekstremedia\LaravelYouTube\Transcript\YtDlpRunner;

/**
 * A YtDlpRunner double: never spawns a process. Configured with either a
 * canned YtDlpProcessResult (or a sequence of them, one per successive
 * call, for scenarios like ChannelLister::listUploads() that page over
 * several spawns) or a "binary is missing" failure, and records the
 * argv it was handed - every call's, not just the last - so tests can
 * assert on it.
 */
final class FakeYtDlpRunner implements YtDlpRunner
{
    /** @var array<int, string>|null the last call's argv, kept for existing single-call tests */
    public ?array $capturedArgv = null;

    /** the last call's timeout, kept for existing single-call tests */
    public ?int $capturedTimeoutSeconds = null;

    /** @var array<int, array<int, string>> every call's argv, in order */
    public array $capturedArgvCalls = [];

    /** @var array<int, int> every call's timeout, in order */
    public array $capturedTimeoutCalls = [];

    public int $callCount = 0;

    private bool $unavailable = false;

    /**
     * @param  array<int, YtDlpProcessResult>  $results
     */
    private function __construct(
        private readonly array $results,
    ) {}

    public static function returning(YtDlpProcessResult $result): self
    {
        return new self([$result]);
    }

    /**
     * Returns each result in turn for successive calls; the last result
     * in $results is repeated for any call beyond the sequence's length,
     * so a scenario that only cares about the first N calls does not
     * need to guess how many times the code under test will call run().
     *
     * @param  array<int, YtDlpProcessResult>  $results
     */
    public static function sequence(array $results): self
    {
        return new self($results);
    }

    public static function unavailable(): self
    {
        $fake = new self([new YtDlpProcessResult(-1, '', '')]);
        $fake->unavailable = true;

        return $fake;
    }

    public function run(array $argv, int $timeoutSeconds): YtDlpProcessResult
    {
        $this->capturedArgv = $argv;
        $this->capturedTimeoutSeconds = $timeoutSeconds;
        $this->capturedArgvCalls[] = $argv;
        $this->capturedTimeoutCalls[] = $timeoutSeconds;
        $this->callCount++;

        if ($this->unavailable) {
            throw new YtDlpUnavailable('The yt-dlp binary could not be executed.');
        }

        $index = min($this->callCount - 1, count($this->results) - 1);

        return $this->results[$index];
    }
}
