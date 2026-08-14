<?php

namespace Ekstremedia\LaravelYouTube\Exceptions\Transcript;

use Ekstremedia\LaravelYouTube\Exceptions\YouTubeException;

/**
 * The given input did not resolve to a valid YouTube video via
 * VideoId::parse() - neither a bare 11-character id nor a recognised
 * YouTube URL shape on an allow-listed host.
 */
final class InvalidVideoUrl extends YouTubeException
{
    //
}
