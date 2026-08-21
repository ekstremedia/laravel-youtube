<?php

namespace Ekstremedia\LaravelYouTube\Exceptions\Transcript;

use Ekstremedia\LaravelYouTube\Exceptions\YouTubeException;

/**
 * The given input did not resolve to a valid YouTube channel reference
 * via ChannelReference::parse() - neither a bare channel id, a bare
 * handle (e.g. "@kurzgesagt"), nor a recognised channel URL shape on an
 * allow-listed host.
 */
final class InvalidChannelReference extends YouTubeException
{
    //
}
