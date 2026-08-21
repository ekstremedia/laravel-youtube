<?php

namespace Ekstremedia\LaravelYouTube\Transcript;

/**
 * Extracts a YouTube channel reference from a bare channel id, a bare
 * handle (e.g. "@kurzgesagt"), or any of YouTube's channel URL shapes,
 * or returns null if the input does not resolve to one.
 *
 * This is a security boundary, the same as VideoId for video ids: every
 * returned value is later interpolated into a yt-dlp argument (a URL
 * ChannelLister builds itself from ParsedChannelReference::videosTabUrl(),
 * never from the caller's raw string), so each shape is validated
 * against a deliberately tight charset/length pattern before it is ever
 * returned, and host matching is an exact allowlist rather than a
 * substring check.
 */
final class ChannelReference
{
    /**
     * YouTube's channel id format: "UC" followed by 22 characters from
     * the base64url-ish charset YouTube uses for ids. Also re-used by
     * ChannelLister to defensively re-validate a channel id that came
     * back from yt-dlp's own JSON output before that id is interpolated
     * into a further yt-dlp argument (yt-dlp's JSON is third-party
     * input, the same posture TranscriptFetcher takes toward it - see
     * assertSafeCaptionUrl()).
     */
    public const CHANNEL_ID_PATTERN = '/^UC[0-9A-Za-z_-]{22}$/D';

    /**
     * A YouTube handle: "@" followed by 3-30 characters of letters,
     * digits, underscore, period or hyphen (YouTube's published handle
     * rules, verified against the current Google support documentation
     * as of 2026-08-21). This does not enforce every handle rule YouTube
     * applies at creation time (e.g. "no consecutive periods") - it only
     * needs to be tight enough that nothing outside this charset ever
     * reaches argv, not a full replica of YouTube's own validator.
     */
    private const HANDLE_PATTERN = '/^@[A-Za-z0-9_.-]{3,30}$/D';

    /**
     * A legacy custom URL ("/c/Name") or legacy username ("/user/Name")
     * segment: letters, digits, underscore or hyphen, 1-100 characters.
     * Both legacy shapes shared the same charset historically; YouTube
     * no longer issues new ones of either kind, but old channels still
     * resolve through them.
     */
    private const CUSTOM_SEGMENT_PATTERN = '/^[A-Za-z0-9_-]{1,100}$/D';

    /**
     * Hosts allowed to resolve a channel reference from, exactly - never
     * matched with str_contains/str_ends_with, which
     * "evil-youtube.com.attacker.net" would pass. youtu.be is omitted
     * deliberately: it is YouTube's short *video* link domain and has
     * never served channel URLs.
     */
    private const ALLOWED_HOSTS = [
        'youtube.com',
        'www.youtube.com',
        'm.youtube.com',
        'music.youtube.com',
    ];

    public static function parse(string $input): ?ParsedChannelReference
    {
        $input = trim($input);

        if ($input === '') {
            return null;
        }

        if (preg_match(self::CHANNEL_ID_PATTERN, $input) === 1) {
            return ParsedChannelReference::channelId($input);
        }

        if (preg_match(self::HANDLE_PATTERN, $input) === 1) {
            return ParsedChannelReference::handle($input);
        }

        return self::fromUrl($input);
    }

    private static function fromUrl(string $input): ?ParsedChannelReference
    {
        $parts = parse_url($input);

        if ($parts === false || ! isset($parts['host'], $parts['scheme'])) {
            return null;
        }

        if (! in_array($parts['scheme'], ['http', 'https'], true)) {
            return null;
        }

        $host = strtolower($parts['host']);

        if (! in_array($host, self::ALLOWED_HOSTS, true)) {
            return null;
        }

        // explode() always returns at least one element, even for an
        // empty string, so $segments[0] is never absent (mirrors the
        // same reasoning VideoId::fromUrl() uses for its own explode()).
        $segments = explode('/', trim($parts['path'] ?? '', '/'));
        $first = $segments[0];

        if ($first !== '' && $first[0] === '@') {
            return preg_match(self::HANDLE_PATTERN, $first) === 1
                ? ParsedChannelReference::handle($first)
                : null;
        }

        // channel/UC..., c/CustomName and user/LegacyName all need a
        // second segment; explode() on a path with no slash yields a
        // single-element array, so $segments[1] being absent here is a
        // normal "no second segment" case, not an error.
        $second = $segments[1] ?? null;

        if ($second === null) {
            return null;
        }

        return match ($first) {
            'channel' => preg_match(self::CHANNEL_ID_PATTERN, $second) === 1
                ? ParsedChannelReference::channelId($second)
                : null,
            'c' => preg_match(self::CUSTOM_SEGMENT_PATTERN, $second) === 1
                ? ParsedChannelReference::customName($second)
                : null,
            'user' => preg_match(self::CUSTOM_SEGMENT_PATTERN, $second) === 1
                ? ParsedChannelReference::legacyUser($second)
                : null,
            default => null,
        };
    }
}
