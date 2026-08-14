<?php

namespace Ekstremedia\LaravelYouTube\Transcript;

/**
 * The single caption track CaptionTrackSelector chose, and the raw
 * per-format entries yt-dlp reported for it (one per container: vtt,
 * srt, json3, ...).
 */
final readonly class SelectedCaptionTrack
{
    /**
     * @param  array<int, array<string, mixed>>  $formats  raw yt-dlp format
     *                                                     entries for this
     *                                                     track, each shaped
     *                                                     like {ext, url,
     *                                                     name?, ...}
     */
    public function __construct(
        public string $language,
        public bool $isGenerated,
        public array $formats,
    ) {}

    /**
     * The human-readable language name yt-dlp attached to this track
     * (e.g. "English", "Japanese"), if any format entry carried one.
     */
    public function languageName(): ?string
    {
        foreach ($this->formats as $format) {
            $name = $format['name'] ?? null;

            if (is_string($name) && $name !== '') {
                return $name;
            }
        }

        return null;
    }

    /**
     * The download URL for a given container format (e.g. "json3"), or
     * null if this track was not offered in that format.
     */
    public function formatUrl(string $ext): ?string
    {
        foreach ($this->formats as $format) {
            if (($format['ext'] ?? null) === $ext) {
                $url = $format['url'] ?? null;

                return is_string($url) ? $url : null;
            }
        }

        return null;
    }
}
