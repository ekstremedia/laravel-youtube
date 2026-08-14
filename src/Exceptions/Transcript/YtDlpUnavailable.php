<?php

namespace Ekstremedia\LaravelYouTube\Exceptions\Transcript;

use Ekstremedia\LaravelYouTube\Exceptions\YouTubeException;

/**
 * The yt-dlp binary itself could not be executed (not installed, not on
 * PATH, or not executable) - this is an environment problem, not a
 * property of the requested video.
 */
final class YtDlpUnavailable extends YouTubeException
{
    //
}
