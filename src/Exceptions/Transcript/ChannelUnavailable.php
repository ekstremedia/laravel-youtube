<?php

namespace Ekstremedia\LaravelYouTube\Exceptions\Transcript;

use Ekstremedia\LaravelYouTube\Exceptions\YouTubeException;

/**
 * The channel reference was well-formed but yt-dlp could not find or
 * access the channel it points to (a handle/custom URL/legacy username
 * that no longer resolves to any channel, or a channel that has been
 * terminated). Distinct from InvalidChannelReference, which never
 * reaches yt-dlp at all.
 */
final class ChannelUnavailable extends YouTubeException
{
    //
}
