<?php

namespace Ekstremedia\LaravelYouTube\Transcript;

use Ekstremedia\LaravelYouTube\Exceptions\Transcript\YtDlpFailed;
use Ekstremedia\LaravelYouTube\Exceptions\Transcript\YtDlpUnavailable;
use Symfony\Component\Process\Exception\ProcessStartFailedException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\ExecutableFinder;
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
 * touches a shell" either.
 *
 * A missing binary is therefore primarily detected *before* spawning
 * anything, via a Symfony\Component\Process\ExecutableFinder pre-check
 * (see isExecutableAvailable()). That check is platform-independent: it
 * knows about PATH, and about PATHEXT/".exe" on Windows. It deliberately
 * does not delegate a binary that looks like a path (contains a
 * directory separator, e.g. "/usr/local/bin/yt-dlp" as used on the
 * deployment hosts) to ExecutableFinder, because ExecutableFinder's own
 * lookup refuses names containing a slash and would report a genuinely
 * present, executable file as missing; that case is checked directly
 * with is_executable() instead.
 *
 * The exit-code check further down is only a backstop for the race
 * where the binary disappears between the pre-check and the spawn. It
 * is deliberately platform-aware rather than POSIX-only: a POSIX shell
 * reports "could not execute the command" via exit 127 (not found) or
 * 126 (found but not executable) - confirmed directly on
 * php:8.4-cli-alpine, where a missing binary surfaces as a completed
 * process with exit 127 and a shell "not found" message rather than a
 * ProcessStartFailedException, because of the array-exec-fails-so-retry-
 * via-shell fallback described above. Windows' cmd.exe instead reports
 * an unrecognised command as exit code 9009, and sometimes exit 1 with
 * an "is not recognized as an internal or external command" message on
 * stderr - exit 1 alone is an entirely ordinary yt-dlp failure and is
 * NOT treated as "binary missing"; only that specific stderr text is.
 */
final class SymfonyYtDlpRunner implements YtDlpRunner
{
    /**
     * Exit codes a shell uses to report "could not execute the command"
     * (POSIX: 127 command not found, 126 found but not executable;
     * Windows cmd.exe: 9009 command not found). yt-dlp itself never
     * legitimately exits with these.
     */
    private const COMMAND_NOT_EXECUTABLE_EXIT_CODES = [126, 127, 9009];

    /**
     * The message cmd.exe prints on stderr for an unrecognised command.
     * Windows sometimes reports this case as exit code 1 rather than
     * 9009, so the exit code alone cannot distinguish it from an
     * ordinary yt-dlp failure - the message text is the only reliable
     * signal in that case.
     */
    private const WINDOWS_COMMAND_NOT_FOUND_NEEDLE = 'is not recognized as an internal or external command';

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

        if (! $this->isExecutableAvailable($this->allowedBinary)) {
            throw new YtDlpUnavailable(
                'The yt-dlp binary could not be found. Check that it is installed and on PATH.',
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

        if (
            in_array($exitCode, self::COMMAND_NOT_EXECUTABLE_EXIT_CODES, true)
            || str_contains($stderr, self::WINDOWS_COMMAND_NOT_FOUND_NEEDLE)
        ) {
            throw new YtDlpUnavailable(
                'The yt-dlp binary could not be executed. Check that it is installed and on PATH.',
            );
        }

        return new YtDlpProcessResult($exitCode, $process->getOutput(), $stderr);
    }

    /**
     * Resolves whether the configured binary can actually be executed,
     * without spawning it. A name containing a directory separator (an
     * absolute or relative path, e.g. "/usr/local/bin/yt-dlp") is
     * checked directly with is_executable() - Symfony's ExecutableFinder
     * deliberately refuses to resolve such names (its PATH lookup joins
     * "$dir . DIRECTORY_SEPARATOR . $name", and its POSIX fallback via
     * `command -v` explicitly bails out when $name contains a slash),
     * so asking it about a path would report a genuinely present,
     * executable file as missing. A bare command name (e.g. "yt-dlp") is
     * resolved via ExecutableFinder, which searches PATH and, on
     * Windows, PATHEXT.
     */
    private function isExecutableAvailable(string $binary): bool
    {
        if (str_contains($binary, '/') || str_contains($binary, '\\')) {
            return is_file($binary) && is_executable($binary);
        }

        return (new ExecutableFinder)->find($binary) !== null;
    }
}
