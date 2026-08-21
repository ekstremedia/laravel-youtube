<?php

namespace Ekstremedia\LaravelYouTube\Transcript;

/**
 * A channel resolved from a URL/handle/id via ChannelLister::resolve():
 * enough identity to display it and to list its uploads without a
 * second lookup.
 */
final readonly class ResolvedChannel
{
    public function __construct(
        public string $channelId,
        public string $title,
        public string $thumbnailUrl,
        public string $uploadsPlaylistId,
    ) {}
}
