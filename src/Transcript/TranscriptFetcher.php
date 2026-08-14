<?php

namespace Ekstremedia\LaravelYouTube\Transcript;

use Ekstremedia\LaravelYouTube\Exceptions\Transcript\InvalidVideoUrl;
use Ekstremedia\LaravelYouTube\Exceptions\Transcript\NoCaptionsAvailable;
use Ekstremedia\LaravelYouTube\Exceptions\Transcript\RateLimited;
use Ekstremedia\LaravelYouTube\Exceptions\Transcript\VideoUnavailable;
use Ekstremedia\LaravelYouTube\Exceptions\Transcript\YtDlpFailed;
use Illuminate\Support\Facades\Http;
use JsonException;
use Throwable;

/**
 * Fetches a YouTube video's spoken-text transcript with no OAuth: one
 * yt-dlp metadata dump (subtitles + automatic_captions catalog, no
 * media), then one HTTP request for the single selected caption track.
 *
 * This is deliberately not the OAuth captions.download path in
 * YouTubeService - that only ever succeeds for videos the authenticated
 * identity owns. This path works for any public video and never spawns
 * more than one process or requests more than one caption track, because
 * a third track request on the same video is what measurably earns a
 * 429 (see CaptionTrackSelector and RateLimited).
 */
final class TranscriptFetcher
{
    /**
     * Hosts the single caption-track download is allowed to land on.
     * yt-dlp's json3 URLs are observed on www.youtube.com; googlevideo.com
     * is allow-listed too since other yt-dlp formats (and future
     * caption-serving changes) use that host for the same purpose. The
     * URL comes from yt-dlp's own JSON output, which this package does
     * not otherwise trust, so this is checked before ever issuing the
     * request rather than assumed safe because "it came from yt-dlp".
     */
    private const ALLOWED_CAPTION_HOSTS = ['youtube.com', 'googlevideo.com'];

    /**
     * @param  array<string, mixed>  $config  the "transcript" section of config/youtube.php
     */
    public function __construct(
        private readonly YtDlpRunner $runner,
        private readonly CaptionTrackSelector $selector,
        private readonly array $config,
    ) {}

    public function fetch(string $input, ?string $language = null): TranscriptResult
    {
        $id = VideoId::parse($input);

        if ($id === null) {
            // Deliberately does not echo $input: it is raw, unbounded,
            // unsanitised caller input, and a message consuming apps may
            // render or log should not carry attacker-controlled text
            // (e.g. embedded newlines for log injection).
            throw new InvalidVideoUrl('The given input is not a valid YouTube video id or URL.');
        }

        // Built from the validated id, never from the caller's original
        // string - VideoId::parse() is the security boundary here.
        $watchUrl = 'https://www.youtube.com/watch?v=' . $id;

        $argv = [
            (string) ($this->config['binary'] ?? 'yt-dlp'),
            '--js-runtimes', (string) ($this->config['js_runtime'] ?? 'node'),
            '-J',
            '--skip-download',
            '--no-playlist',
            '--no-warnings',
            $watchUrl,
        ];

        $process = $this->runner->run($argv, (int) ($this->config['process_timeout'] ?? 60));

        if (! $process->successful()) {
            throw $this->mapProcessFailure($process);
        }

        try {
            /** @var array<string, mixed> $metadata */
            $metadata = json_decode($process->stdout, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new YtDlpFailed(
                'yt-dlp returned output that could not be parsed as JSON.',
                $this->stderrTail($process->stderr),
                $e,
            );
        }

        $this->assertFetchable($metadata);

        $subtitles = is_array($metadata['subtitles'] ?? null) ? $metadata['subtitles'] : [];
        $automaticCaptions = is_array($metadata['automatic_captions'] ?? null) ? $metadata['automatic_captions'] : [];

        $track = $this->selector->select(
            $subtitles,
            $automaticCaptions,
            $language,
            is_array($this->config['preferred_languages'] ?? null) ? $this->config['preferred_languages'] : [],
        );

        if ($track === null) {
            throw new NoCaptionsAvailable('No usable caption track is available for video "' . $id . '".');
        }

        $trackUrl = $track->formatUrl('json3');

        if ($trackUrl === null) {
            throw new NoCaptionsAvailable('The selected caption track for video "' . $id . '" has no json3 format.');
        }

        $this->assertSafeCaptionUrl($trackUrl, $id);

        try {
            $cues = Json3Parser::parse($this->fetchTrack($trackUrl, $id));
        } catch (JsonException $e) {
            throw new YtDlpFailed(
                'The caption track for video "' . $id . '" could not be parsed as JSON.',
                previous: $e,
            );
        }

        if ($cues->cues === []) {
            throw new NoCaptionsAvailable('The caption track for video "' . $id . '" produced no cues.');
        }

        return new TranscriptResult(
            videoId: $id,
            title: (string) ($metadata['title'] ?? ''),
            channel: (string) ($metadata['channel'] ?? ''),
            durationSeconds: (int) ($metadata['duration'] ?? 0),
            uploadDate: (string) ($metadata['upload_date'] ?? ''),
            thumbnailUrl: (string) ($metadata['thumbnail'] ?? ''),
            language: $track->language,
            languageName: $track->languageName(),
            isGenerated: $track->isGenerated,
            cues: $cues,
        );
    }

    /**
     * Refuses to fetch a caption URL that isn't HTTPS on an allow-listed
     * host, before ever issuing the request - a defence against yt-dlp's
     * JSON output (untrusted, effectively third-party input) steering
     * this server-side fetch (SSRF) at an arbitrary URL.
     */
    private function assertSafeCaptionUrl(string $url, string $id): void
    {
        $parts = parse_url($url);
        $scheme = $parts['scheme'] ?? null;
        $host = isset($parts['host']) ? strtolower($parts['host']) : null;

        if ($scheme !== 'https' || $host === null || ! $this->isAllowedCaptionHost($host)) {
            throw new YtDlpFailed(
                'yt-dlp returned a caption track URL on an untrusted host for video "' . $id . '"; refusing to fetch it.',
            );
        }
    }

    private function isAllowedCaptionHost(string $host): bool
    {
        foreach (self::ALLOWED_CAPTION_HOSTS as $allowed) {
            if ($host === $allowed || str_ends_with($host, '.' . $allowed)) {
                return true;
            }
        }

        return false;
    }

    private function fetchTrack(string $url, string $id): string
    {
        $timeout = (int) ($this->config['http_timeout'] ?? 30);

        try {
            $response = Http::timeout($timeout)
                ->withoutRedirecting()
                ->get($url);
        } catch (Throwable $e) {
            throw new YtDlpFailed('Fetching the caption track for video "' . $id . '" failed.', previous: $e);
        }

        if ($response->status() === 429) {
            throw new RateLimited('YouTube rate-limited the caption track request for video "' . $id . '".');
        }

        if ($response->failed()) {
            throw new YtDlpFailed(
                'Fetching the caption track for video "' . $id . '" failed with HTTP ' . $response->status() . '.',
            );
        }

        return $response->body();
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function assertFetchable(array $metadata): void
    {
        $maxDuration = (int) ($this->config['max_duration'] ?? PHP_INT_MAX);
        $duration = (int) ($metadata['duration'] ?? 0);

        if ($maxDuration > 0 && $duration > $maxDuration) {
            throw new VideoUnavailable(
                'The video is ' . $duration . ' seconds long, which exceeds the configured maximum of ' . $maxDuration . ' seconds.',
            );
        }

        $isLive = (bool) ($metadata['is_live'] ?? false);
        $liveStatus = $metadata['live_status'] ?? null;

        // "is_live"/"is_upcoming": the stream hasn't finished, so there is
        // nothing to transcribe yet. "post_live": the stream just ended -
        // captions for it are not available yet either, and yt-dlp cannot
        // tell this fetcher when they will be.
        if ($isLive || in_array($liveStatus, ['is_live', 'is_upcoming', 'post_live'], true)) {
            throw new VideoUnavailable(
                'The video is a live stream that is in progress or has just ended, so it has no finished transcript yet.',
            );
        }
    }

    private function mapProcessFailure(YtDlpProcessResult $process): Throwable
    {
        $stderr = $process->stderr;

        if ($this->looksRateLimited($stderr)) {
            return new RateLimited('YouTube rate-limited the yt-dlp metadata request.');
        }

        foreach (['Video unavailable', 'Private video', 'members-only'] as $needle) {
            if (str_contains($stderr, $needle)) {
                return new VideoUnavailable('The video is unavailable (' . $needle . ').');
            }
        }

        return new YtDlpFailed('yt-dlp exited with a non-zero status.', $this->stderrTail($stderr));
    }

    /**
     * Anchored to yt-dlp's actual error text rather than a bare
     * `str_contains($stderr, '429')`, which would also match the digits
     * "429" inside a video id, URL or byte count. "Sign in to confirm
     * you're not a bot" is the same underlying YouTube throttling
     * condition surfaced a different way, so it maps here too.
     */
    private function looksRateLimited(string $stderr): bool
    {
        if (str_contains($stderr, 'HTTP Error 429') || str_contains($stderr, 'Too Many Requests')) {
            return true;
        }

        return str_contains($stderr, 'Sign in to confirm') && str_contains($stderr, 'bot');
    }

    private function stderrTail(string $stderr, int $lines = 20): string
    {
        $all = preg_split('/\R/', trim($stderr)) ?: [];

        return implode("\n", array_slice($all, -$lines));
    }
}
