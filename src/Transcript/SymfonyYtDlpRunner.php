<?php

namespace Ekstremedia\LaravelYouTube\Transcript;

use Ekstremedia\LaravelYouTube\Exceptions\Transcript\YtDlpFailed;
use Ekstremedia\LaravelYouTube\Exceptions\Transcript\YtDlpUnavailable;
use Symfony\Component\Process\Exception\ProcessStartFailedException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Runs a given argv via Symfony Process. Deliberately does no argv
 * construction of its own - it executes exactly the array it is handed.
 *
 * Symfony normally spawns argv[0] directly via proc_open(), so an
 * argument such as the watch URL is a discrete argv element and is never
 * concatenated into a shell string. Symfony's *fallback* path is the one
 * exception worth knowing about: if the direct exec fails to spawn at
 * all (e.g. array-form exec is unsupported for the working directory),
 * it retries by re-running the same argv through a shell, still with
 * every argument individually escaped via its own
 * buildShellCommandline() - not a naive concatenation, but not "never
 * touches a shell" either. That fallback is also why a missing binary
 * on this platform does not throw: it surfaces as a completed process
 * with exit code 127 and a shell "not found" message, which is detected
 * below rather than relied upon to throw.
 */
final class SymfonyYtDlpRunner implements YtDlpRunner
{
    /**
     * Exit codes a POSIX shell uses to report "could not execute the
     * command" (127: command not found, 126: found but not executable).
     * yt-dlp itself never legitimately exits with these.
     */
    private const COMMAND_NOT_EXECUTABLE_EXIT_CODES = [126, 127];

    public function __construct(
        private readonly string $allowedBinary,
    ) {}

    public function run(array $argv, int $timeoutSeconds): YtDlpProcessResult
    {
        // This class is bound in the consuming application's container,
        // so `app(YtDlpRunner::class)->run($argv, ...)` is effectively a
        // published capability to execute an arbitrary argv. Refusing
        // anything whose argv[0] is not the one binary this package was
        // configured to run is a cheap, meaningful backstop against a
        // caller (or a future bug in TranscriptFetcher) substituting a
        // different executable.
        if (($argv[0] ?? null) !== $this->allowedBinary) {
            throw new YtDlpUnavailable(
                'Refusing to execute an argv whose binary does not match the configured yt-dlp binary.',
            );
        }

        $process = new Process($argv);

        $process->setTimeout($timeoutSeconds);

        try {
            $process->run();
        } catch (ProcessTimedOutException $e) {
            throw new YtDlpFailed(
                'yt-dlp did not finish within ' . $timeoutSeconds . ' seconds.',
                previous: $e,
            );
        } catch (ProcessStartFailedException $e) {
            throw new YtDlpUnavailable(
                'The yt-dlp binary could not be executed. Check that it is installed and on PATH.',
                previous: $e,
            );
        } catch (Throwable $e) {
            // Anything else Symfony's Process can throw is still wrapped
            // rather than left to escape as a raw, non-package exception
            // - but it is not assumed to mean "binary missing", so it is
            // not YtDlpUnavailable.
            throw new YtDlpFailed('yt-dlp could not be run.', previous: $e);
        }

        $exitCode = $process->getExitCode() ?? -1;
        $stderr = $process->getErrorOutput();

        if (in_array($exitCode, self::COMMAND_NOT_EXECUTABLE_EXIT_CODES, true)) {
            throw new YtDlpUnavailable(
                'The yt-dlp binary could not be executed. Check that it is installed and on PATH.',
            );
        }

        return new YtDlpProcessResult($exitCode, $process->getOutput(), $stderr);
    }
}
