<?php

namespace Ekstremedia\LaravelYouTube\Transcript;

use Ekstremedia\LaravelYouTube\Exceptions\Transcript\YtDlpUnavailable;

/**
 * Runs a fully-built argv as a subprocess and reports how it went.
 * Implementations are the only place in the package allowed to spawn a
 * process. The caller (TranscriptFetcher) owns building the argv, so
 * tests can assert on exactly what it handed the runner - including that
 * it never interpolated a shell string and that flags like
 * "--no-playlist" are present.
 */
interface YtDlpRunner
{
    /**
     * @param  array<int, string>  $argv  the full command, argv[0] is the
     *                                    binary. Never built from raw,
     *                                    unvalidated user input - the
     *                                    caller is responsible for that.
     *
     * @throws YtDlpUnavailable if the binary itself could not be executed
     *                          (missing, not on PATH, not executable). A
     *                          completed run that merely exited non-zero
     *                          is not this - it is returned as a
     *                          YtDlpProcessResult for the caller to
     *                          inspect.
     */
    public function run(array $argv, int $timeoutSeconds): YtDlpProcessResult;
}
