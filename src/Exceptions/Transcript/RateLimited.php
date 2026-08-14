<?php

namespace Ekstremedia\LaravelYouTube\Exceptions\Transcript;

use Ekstremedia\LaravelYouTube\Exceptions\YouTubeException;

/**
 * YouTube returned HTTP 429 for either the yt-dlp metadata request or the
 * subsequent caption track download. Distinct from NoCaptionsAvailable:
 * the caller should retry later rather than concluding the video has no
 * captions.
 */
final class RateLimited extends YouTubeException
{
    //
}
