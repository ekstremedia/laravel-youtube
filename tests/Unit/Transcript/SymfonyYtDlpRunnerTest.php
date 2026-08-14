<?php

use Ekstremedia\LaravelYouTube\Exceptions\Transcript\YtDlpFailed;
use Ekstremedia\LaravelYouTube\Exceptions\Transcript\YtDlpUnavailable;
use Ekstremedia\LaravelYouTube\Transcript\SymfonyYtDlpRunner;

/**
 * These tests exercise the real Symfony Process path, not a fake - the
 * concrete case this guards is a missing binary being reported as
 * YtDlpFailed instead of YtDlpUnavailable, which a fake runner (that
 * simply throws whatever it's told to) cannot catch: only the real
 * Process integration can, because the failure mode is specific to how
 * a shell reports "command not found" (exit 127) after Symfony's
 * array-exec-fails-so-retry-via-shell fallback.
 */
test('a genuinely missing binary is reported as YtDlpUnavailable, not YtDlpFailed or a raw exception', function () {
    $binary = 'yt-dlp-definitely-missing-xyz';
    $runner = new SymfonyYtDlpRunner($binary);

    expect(fn () => $runner->run([$binary, '--version'], 5))
        ->toThrow(YtDlpUnavailable::class);
});

test('refuses to run an argv whose binary does not match the configured one, without spawning anything', function () {
    $runner = new SymfonyYtDlpRunner('yt-dlp');

    expect(fn () => $runner->run(['not-yt-dlp', '--version'], 5))
        ->toThrow(YtDlpUnavailable::class);
});

test('a real process that exceeds its timeout is reported as YtDlpFailed, not YtDlpUnavailable', function () {
    $runner = new SymfonyYtDlpRunner('sleep');

    expect(fn () => $runner->run(['sleep', '5'], 1))
        ->toThrow(YtDlpFailed::class);
});

test('a real process that runs and exits non-zero for an ordinary reason is returned as a result, not thrown', function () {
    $runner = new SymfonyYtDlpRunner('sh');

    $result = $runner->run(['sh', '-c', 'exit 3'], 5);

    expect($result->successful())->toBeFalse()
        ->and($result->exitCode)->toBe(3);
});

test('a real process that exits 1 for an ordinary reason is not misreported as YtDlpUnavailable', function () {
    // Exit code 1 is an entirely ordinary yt-dlp failure (e.g. "video
    // unavailable") and must never be treated as "binary missing" - only
    // Windows' specific "is not recognized as an internal or external
    // command" stderr text should be, and this process does not print it.
    $runner = new SymfonyYtDlpRunner('sh');

    $result = $runner->run(['sh', '-c', 'echo "video unavailable" >&2; exit 1'], 5);

    expect($result->successful())->toBeFalse()
        ->and($result->exitCode)->toBe(1)
        ->and($result->stderr)->toContain('video unavailable');
});
