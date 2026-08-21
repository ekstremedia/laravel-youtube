<?php

namespace Ekstremedia\LaravelYouTube\Transcript;

/**
 * Extracts a YouTube video ID from a bare ID or any of YouTube's URL
 * shapes, or returns null if the input does not resolve to one.
 *
 * This is a security boundary: the returned value is later passed as a
 * subprocess argument, so it is validated against the strict
 * `[A-Za-z0-9_-]{11}` id charset before ever being returned, and host
 * matching is an exact allowlist rather than a substring check.
 */
final class VideoId
{
    private const ID_PATTERN = '/^[A-Za-z0-9_-]{11}$/D';

    /**
     * Hosts allowed to resolve a video ID from, exactly - never matched
     * with str_contains/str_ends_with, which "evil-youtube.com.attacker.net"
     * would pass.
     */
    private const ALLOWED_HOSTS = [
        'youtube.com',
        'www.youtube.com',
        'm.youtube.com',
        'music.youtube.com',
        'youtu.be',
        'www.youtu.be',
    ];

    public static function parse(string $input): ?string
    {
        $input = trim($input);

        if ($input === '') {
            return null;
        }

        if (preg_match(self::ID_PATTERN, $input) === 1) {
            return $input;
        }

        return self::fromUrl($input);
    }

    private static function fromUrl(string $input): ?string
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

        $path = $parts['path'] ?? '';

        if ($host === 'youtu.be' || $host === 'www.youtu.be') {
            $candidate = trim($path, '/');

            return self::validate($candidate);
        }

        if ($path === '/watch') {
            parse_str($parts['query'] ?? '', $query);

            return self::validate(is_string($query['v'] ?? null) ? $query['v'] : null);
        }

        foreach (['/shorts/', '/embed/', '/live/'] as $prefix) {
            if (str_starts_with($path, $prefix)) {
                $rest = substr($path, strlen($prefix));
                $segments = explode('/', $rest);

                // explode() always returns at least one element, even
                // for an empty string, so $segments[0] is never absent.
                return self::validate($segments[0]);
            }
        }

        return null;
    }

    private static function validate(?string $candidate): ?string
    {
        if ($candidate === null) {
            return null;
        }

        return preg_match(self::ID_PATTERN, $candidate) === 1 ? $candidate : null;
    }
}
