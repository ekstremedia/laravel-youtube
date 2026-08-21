<?php

namespace Ekstremedia\LaravelYouTube\Transcript;

use Ekstremedia\LaravelYouTube\Exceptions\Transcript\ChannelUnavailable;
use Ekstremedia\LaravelYouTube\Exceptions\Transcript\InvalidChannelReference;
use Ekstremedia\LaravelYouTube\Exceptions\Transcript\RateLimited;
use Ekstremedia\LaravelYouTube\Exceptions\Transcript\YtDlpFailed;
use JsonException;
use Throwable;

/**
 * Resolves a YouTube channel URL/handle/id to its identity, and lists
 * every video it has uploaded - both with no OAuth, via yt-dlp's
 * `--flat-playlist` metadata mode, and never downloading any media.
 *
 * Paging, measured directly against real channels (2026-08-21):
 * `yt-dlp -J --flat-playlist <channel videos-tab or uploads-playlist URL>`
 * with no `--playlist-items` at all does return every entry in a single
 * process - confirmed up to 6,507 entries (a large news channel) in one
 * ~65s run, and 249 entries (a mid-sized channel) in under 4s. yt-dlp is
 * walking YouTube's own continuation tokens internally; nothing about
 * `--flat-playlist` truncates the result on its own. That single-spawn
 * behaviour is deliberately not relied on here anyway: an unbounded
 * request has no way to bound a single process's runtime for a channel
 * with tens of thousands of uploads, and no natural point to apply
 * `process_timeout` to only *part* of the work. listUploads() instead
 * requests fixed-size ranges via `--playlist-items {start}-{end}`
 * (confirmed to slice cheaply - requesting items 1-1 against a
 * 6,507-video channel returned in ~1.2s, not the ~65s a full listing
 * took), and stops as soon as a page comes back with fewer entries than
 * requested - confirmed directly that a range entirely past the end of
 * the channel returns `"entries": []` with a normal exit 0, not an
 * error, so that is a safe, unambiguous "no more pages" signal. A hard
 * `max_pages` cap is kept as a backstop in case that signal is ever
 * wrong for some channel shape this wasn't tested against.
 */
final class ChannelLister
{
    /**
     * @param  array<string, mixed>  $config  the "channel" section of config/youtube.php
     */
    public function __construct(
        private readonly YtDlpRunner $runner,
        private readonly array $config,
    ) {}

    public function resolve(string $input): ResolvedChannel
    {
        $ref = ChannelReference::parse($input);

        if ($ref === null) {
            // Deliberately does not echo $input - see VideoId/
            // TranscriptFetcher's InvalidVideoUrl for the same reasoning
            // (raw caller input is not safe to fold into a message that
            // may be logged or rendered).
            throw new InvalidChannelReference('The given input is not a valid YouTube channel id, handle, or URL.');
        }

        $metadata = $this->fetchListingPage($ref->videosTabUrl(), '1-1');

        $channelId = (string) ($metadata['channel_id'] ?? '');

        if (preg_match(ChannelReference::CHANNEL_ID_PATTERN, $channelId) !== 1) {
            // yt-dlp's JSON is third-party input, the same posture
            // TranscriptFetcher takes toward a caption track URL (see
            // assertSafeCaptionUrl()) - a channel id that doesn't match
            // YouTube's own format is refused rather than trusted and
            // handed to a further yt-dlp argument.
            throw new YtDlpFailed('yt-dlp returned an unexpected channel id shape; refusing to use it.');
        }

        $title = (string) ($metadata['channel'] ?? ($metadata['title'] ?? ''));

        return new ResolvedChannel(
            channelId: $channelId,
            title: $title,
            thumbnailUrl: $this->bestThumbnailUrl(is_array($metadata['thumbnails'] ?? null) ? $metadata['thumbnails'] : []),
            uploadsPlaylistId: self::uploadsPlaylistIdFor($channelId),
        );
    }

    /**
     * @return array<int, ChannelVideo>
     */
    public function listUploads(string $channelId, ?int $pageSize = null, ?int $maxPages = null): array
    {
        if (preg_match(ChannelReference::CHANNEL_ID_PATTERN, $channelId) !== 1) {
            throw new InvalidChannelReference('The given channel id is not a valid YouTube channel id.');
        }

        $pageSize = max(1, $pageSize ?? (int) ($this->config['page_size'] ?? 200));
        $maxPages = max(1, $maxPages ?? (int) ($this->config['max_pages'] ?? 100));

        $url = 'https://www.youtube.com/playlist?list=' . self::uploadsPlaylistIdFor($channelId);

        $videos = [];
        $seen = [];

        for ($page = 0; $page < $maxPages; $page++) {
            $start = $page * $pageSize + 1;
            $end = $start + $pageSize - 1;

            $metadata = $this->fetchListingPage($url, $start . '-' . $end);
            $entries = is_array($metadata['entries'] ?? null) ? $metadata['entries'] : [];

            if ($entries === []) {
                break;
            }

            foreach ($entries as $entry) {
                if (! is_array($entry)) {
                    continue;
                }

                $videoId = (string) ($entry['id'] ?? '');

                if ($videoId === '' || isset($seen[$videoId])) {
                    // A duplicate would only appear if yt-dlp's paging
                    // ever repeated a page; skipping it keeps that from
                    // producing a duplicate entry. $maxPages, not this,
                    // is what actually bounds the loop.
                    continue;
                }

                $seen[$videoId] = true;

                $videos[] = new ChannelVideo(
                    videoId: $videoId,
                    title: (string) ($entry['title'] ?? ''),
                    durationSeconds: isset($entry['duration']) && is_numeric($entry['duration']) ? (int) $entry['duration'] : null,
                    viewCount: isset($entry['view_count']) && is_numeric($entry['view_count']) ? (int) $entry['view_count'] : null,
                );
            }

            if (count($entries) < $pageSize) {
                // Fewer entries than requested means this was the last
                // page - confirmed directly that requesting the next
                // range past the end returns "entries": [] rather than
                // an error, so there is nothing to gain from spending
                // one more spawn to confirm that.
                break;
            }
        }

        return $videos;
    }

    /**
     * @return array<string, mixed>
     */
    private function fetchListingPage(string $url, string $playlistItemsRange): array
    {
        $argv = [
            (string) ($this->config['binary'] ?? 'yt-dlp'),
            '-J',
            '--skip-download',
            '--flat-playlist',
            '--no-warnings',
            '--playlist-items', $playlistItemsRange,
            $url,
        ];

        $process = $this->runner->run($argv, (int) ($this->config['process_timeout'] ?? 60));

        if (! $process->successful()) {
            throw $this->mapProcessFailure($process);
        }

        try {
            /** @var mixed $metadata */
            $metadata = json_decode($process->stdout, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new YtDlpFailed(
                'yt-dlp returned output that could not be parsed as JSON.',
                $this->stderrTail($process->stderr),
                $e,
            );
        }

        if (! is_array($metadata)) {
            throw new YtDlpFailed('yt-dlp returned unexpected output for a channel listing.');
        }

        /** @var array<string, mixed> $metadata */
        return $metadata;
    }

    /**
     * YouTube's stable (if undocumented) convention: every channel's
     * "uploads" playlist id is its own channel id with the "UC" prefix
     * replaced by "UU". Verified directly (2026-08-21): fetching
     * https://www.youtube.com/playlist?list=UU<rest-of-a-real-channel-id>
     * resolves to that channel's own "Uploads from <channel>" playlist.
     *
     * Deliberately used instead of the channel's "/videos" tab, which
     * was also measured directly on the same real channel and is NOT
     * the same listing: back-to-back requests for the first five items
     * of each returned different ids in a different order, and the
     * items present in the uploads playlist but missing from "/videos"
     * were all ~70s videos (YouTube Shorts, split into their own "/shorts"
     * tab on the current site). "Every video it has uploaded" - this
     * package's stated goal for channel listing - means the uploads
     * playlist, not the tab that hides Shorts.
     */
    private static function uploadsPlaylistIdFor(string $channelId): string
    {
        return 'UU' . substr($channelId, 2);
    }

    /**
     * @param  array<int, array<string, mixed>>  $thumbnails
     */
    private function bestThumbnailUrl(array $thumbnails): string
    {
        // yt-dlp's own convention (also what TranscriptFetcher's
        // per-video "thumbnail" field is set from): extractors append
        // higher-quality entries later, so the last element is the best
        // one available. Measured directly against a real channel dump
        // (2026-08-21): the last entry is consistently the
        // "avatar_uncropped" id - the channel's own profile image at its
        // highest available resolution - never the wide channel banner
        // that appears earlier in the same list.
        $last = end($thumbnails);

        if ($last === false) {
            return '';
        }

        $url = $last['url'] ?? null;

        return is_string($url) ? $url : '';
    }

    private function mapProcessFailure(YtDlpProcessResult $process): Throwable
    {
        $stderr = $process->stderr;

        if ($this->looksRateLimited($stderr)) {
            return new RateLimited('YouTube rate-limited the yt-dlp channel listing request.');
        }

        if ($this->looksNotFound($stderr)) {
            return new ChannelUnavailable('The channel could not be found.');
        }

        return new YtDlpFailed(
            'yt-dlp exited with a non-zero status while listing the channel.',
            $this->stderrTail($stderr),
        );
    }

    /**
     * Anchored to yt-dlp's actual error text - see
     * TranscriptFetcher::looksRateLimited() for why a bare
     * `str_contains($stderr, '429')` is not used.
     */
    private function looksRateLimited(string $stderr): bool
    {
        if (str_contains($stderr, 'HTTP Error 429') || str_contains($stderr, 'Too Many Requests')) {
            return true;
        }

        return str_contains($stderr, 'Sign in to confirm') && str_contains($stderr, 'bot');
    }

    /**
     * Measured directly (2026-08-21) against a handle that does not
     * resolve to any channel: yt-dlp exits non-zero with "HTTP Error
     * 404" and "YouTube said: ERROR - Requested entity was not found"
     * in stderr.
     */
    private function looksNotFound(string $stderr): bool
    {
        foreach (['HTTP Error 404', 'Requested entity was not found', 'This channel does not exist'] as $needle) {
            if (str_contains($stderr, $needle)) {
                return true;
            }
        }

        return false;
    }

    private function stderrTail(string $stderr, int $lines = 20): string
    {
        $all = preg_split('/\R/', trim($stderr)) ?: [];

        return implode("\n", array_slice($all, -$lines));
    }
}
