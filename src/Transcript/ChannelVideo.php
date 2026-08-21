<?php

namespace Ekstremedia\LaravelYouTube\Transcript;

/**
 * One entry from a channel's uploads listing, as reported by yt-dlp's
 * `--flat-playlist` mode.
 *
 * Deliberately thin: flat-playlist entries do not carry an upload date
 * (measured directly - yt-dlp always reports "timestamp": null for a
 * flat-playlist entry, even though the video plainly has one) or a
 * description, only enough to identify the video and hand its id to
 * TranscriptFetcher later. Getting the upload date/description means a
 * second, per-video yt-dlp call, which is exactly what --flat-playlist
 * exists to avoid for a whole-channel listing.
 */
final readonly class ChannelVideo
{
    public function __construct(
        public string $videoId,
        public string $title,
        public ?int $durationSeconds,
        public ?int $viewCount,
    ) {}
}
