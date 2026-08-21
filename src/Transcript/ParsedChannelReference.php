<?php

namespace Ekstremedia\LaravelYouTube\Transcript;

/**
 * A channel reference ChannelReference::parse() has already validated:
 * one of YouTube's four channel-identifier shapes, plus the validated
 * value in that shape's own charset. ChannelLister builds the actual
 * yt-dlp URL from this - never from the caller's original string - the
 * same "extract, validate, then build fresh" discipline VideoId and
 * TranscriptFetcher use for video URLs.
 */
final readonly class ParsedChannelReference
{
    public const KIND_CHANNEL_ID = 'channel_id';

    public const KIND_HANDLE = 'handle';

    public const KIND_CUSTOM_NAME = 'custom_name';

    public const KIND_LEGACY_USER = 'legacy_user';

    private function __construct(
        public string $kind,
        public string $value,
    ) {}

    public static function channelId(string $value): self
    {
        return new self(self::KIND_CHANNEL_ID, $value);
    }

    public static function handle(string $value): self
    {
        return new self(self::KIND_HANDLE, $value);
    }

    public static function customName(string $value): self
    {
        return new self(self::KIND_CUSTOM_NAME, $value);
    }

    public static function legacyUser(string $value): self
    {
        return new self(self::KIND_LEGACY_USER, $value);
    }

    /**
     * The "videos" tab URL for this reference, built entirely from the
     * validated $value - never from raw caller input.
     */
    public function videosTabUrl(): string
    {
        return match ($this->kind) {
            // $this->value already carries the leading "@" for a handle
            // (see ChannelReference::HANDLE_PATTERN), so it is not added
            // again here.
            self::KIND_HANDLE => 'https://www.youtube.com/' . $this->value . '/videos',
            self::KIND_CUSTOM_NAME => 'https://www.youtube.com/c/' . $this->value . '/videos',
            self::KIND_LEGACY_USER => 'https://www.youtube.com/user/' . $this->value . '/videos',
            default => 'https://www.youtube.com/channel/' . $this->value . '/videos',
        };
    }
}
