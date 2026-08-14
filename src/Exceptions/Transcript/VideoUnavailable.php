<?php

namespace Ekstremedia\LaravelYouTube\Exceptions\Transcript;

use Ekstremedia\LaravelYouTube\Exceptions\YouTubeException;

/**
 * The video exists but cannot be transcribed: private, members-only,
 * removed, exceeds the configured maximum duration, or is a live
 * stream still in progress.
 */
final class VideoUnavailable extends YouTubeException
{
    //
}
