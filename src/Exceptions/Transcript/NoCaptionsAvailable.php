<?php

namespace Ekstremedia\LaravelYouTube\Exceptions\Transcript;

use Ekstremedia\LaravelYouTube\Exceptions\YouTubeException;

/**
 * No usable caption track exists for the video: no manual subtitles,
 * no automatic captions in a requested/preferred/original language.
 *
 * This is also thrown when the only automatic-caption entries available
 * are machine-translated variants (e.g. "en-de") - those are never an
 * acceptable substitute, so their existence does not count as "captions
 * available".
 */
final class NoCaptionsAvailable extends YouTubeException
{
    //
}
