<?php

namespace Ekstremedia\LaravelYouTube\Transcript;

/**
 * A fully resolved transcript: the caption track TranscriptFetcher chose
 * for a video, its cues, and enough of the video's own metadata to
 * present or store it without a second lookup.
 */
final readonly class TranscriptResult
{
    public function __construct(
        public string $videoId,
        public string $title,
        public string $channel,
        public int $durationSeconds,
        public string $uploadDate,
        public string $thumbnailUrl,
        public string $language,
        public ?string $languageName,
        public bool $isGenerated,
        public CueCollection $cues,
    ) {}
}
