<?php

namespace Ekstremedia\LaravelYouTube\Exceptions\Transcript;

use Ekstremedia\LaravelYouTube\Exceptions\YouTubeException;
use Throwable;

/**
 * yt-dlp ran but exited non-zero (or the caption track request failed)
 * for a reason that doesn't map to a more specific exception.
 *
 * The raw stderr tail is deliberately kept off getMessage() - it may
 * contain request internals that are fine for a server log but not for
 * a visitor-facing error - and is only reachable via stderrTail().
 */
final class YtDlpFailed extends YouTubeException
{
    public function __construct(
        string $message = 'yt-dlp failed to fetch the video transcript.',
        private readonly ?string $stderrTail = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * The tail of yt-dlp's stderr output, for logging only. Never render
     * this to a visitor.
     */
    public function stderrTail(): ?string
    {
        return $this->stderrTail;
    }
}
