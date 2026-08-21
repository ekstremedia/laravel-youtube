# Changelog

All notable changes to `laravel-youtube` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## v1.0.0 - First version released - 2025-11-12

First stable version of Laravel Youtube upload package

## [Unreleased](https://github.com/ekstremedia/laravel-youtube/compare/v1.1.0 - First version released...HEAD)

## [1.3.2](https://github.com/ekstremedia/laravel-youtube/compare/v1.3.1...v1.3.2) - 2026-08-21

### Fixed

- **OAuth routes and token-refresh scheduling are now opt-in**: the service provider used to
  unconditionally register the OAuth routes (`youtube-authorize`, `youtube/auth`,
  `youtube/callback`, `youtube/revoke`) and schedule `youtube:refresh-tokens` (hourly) /
  `youtube:clear-expired-tokens` (daily), regardless of whether the consuming app uses this
  package's OAuth/token-refresh feature. Both commands query the `youtube_tokens` table via a
  SQL connection; a consumer with no SQL database (e.g. Mongo-only) got `youtube:refresh-tokens`
  throwing `Call to a member function prepare() on null` every hour, forever, via the scheduler.
- New `oauth.enabled` key in `config/youtube.php`, sourced from `YOUTUBE_OAUTH_ENABLED`
  (default `false`). Both the four OAuth routes (still additionally gated by the pre-existing
  `routes.enabled`) and the two scheduled commands now only register when this is `true`.
  Consumers using only the OAuth-free Transcript Fetching / Channel Resolution features need no
  changes; consumers using OAuth (upload/management) must set `YOUTUBE_OAUTH_ENABLED=true`.

## [1.3.0](https://github.com/ekstremedia/laravel-youtube/compare/v1.2.1...v1.3.0) - 2026-08-21

### Added

- **OAuth-Free Channel Resolution and Uploads Listing**: New `ChannelLister`, sharing the same
  `YtDlpRunner` seam as `TranscriptFetcher`, resolves a channel URL/handle/id and lists every
  video it has uploaded, without OAuth credentials.
- `ChannelLister::resolve(string $input): ResolvedChannel` - one `yt-dlp` metadata dump; accepts
  a bare channel id, a bare `@handle`, or a `youtube.com/@handle`, `/channel/UC...`, `/c/Name`, or
  `/user/Name` URL. Returns `ResolvedChannel` (`channelId`, `title`, `thumbnailUrl`,
  `uploadsPlaylistId`).
- `ChannelLister::listUploads(string $channelId, ?int $pageSize = null, ?int $maxPages = null): array<ChannelVideo>` -
  pages a channel's uploads playlist via `--playlist-items {start}-{end}`, one `yt-dlp` spawn per
  page, stopping as soon as a page returns fewer entries than requested. `ChannelVideo` carries
  `videoId`, `title`, `durationSeconds`, `viewCount`.
- `ChannelReference::parse()` accepts a bare channel id (`^UC[0-9A-Za-z_-]{22}$`), a bare
  `@handle`, or any of the URL shapes above, validated against a strict per-shape charset and an
  exact host allowlist before anything reaches a yt-dlp argument.
- New `channel` block in `config/youtube.php` (`binary`, `process_timeout`, `page_size`,
  `max_pages`), overridable via `YOUTUBE_YTDLP_CHANNEL_TIMEOUT`, `YOUTUBE_CHANNEL_PAGE_SIZE`,
  `YOUTUBE_CHANNEL_MAX_PAGES`.
- New exceptions under `Ekstremedia\LaravelYouTube\Exceptions\Transcript`:
  `InvalidChannelReference`, `ChannelUnavailable`. Reuses `RateLimited`, `YtDlpFailed`,
  `YtDlpUnavailable` from the transcript feature - both features share the same yt-dlp process
  outcomes.

### Notes

- Measured directly against real channels (2026-08-21): a channel's "uploads" playlist
  (`UC` → `UU` in the channel id) and its "/videos" tab are *not* the same listing - the
  uploads playlist includes Shorts, which the current "/videos" tab excludes. `listUploads()`
  deliberately uses the uploads playlist so "every video it has uploaded" is accurate.
- A single unbounded `yt-dlp -J --flat-playlist` call *does* return an entire channel's uploads in
  one process (confirmed up to 6,507 entries in ~65s) - `listUploads()` still pages in fixed-size
  chunks anyway, so a single spawn's runtime is bounded and `process_timeout` applies per page
  rather than to one unbounded call.

## [1.2.0](https://github.com/ekstremedia/laravel-youtube/compare/v1.1.0...v1.2.0) - 2026-08-14

### Added

- **OAuth-Free Transcript Fetching**: New `YouTubeTranscript` facade fetches any public video's
  spoken text (manual subtitles, or auto-generated captions when the uploader didn't write any)
  without OAuth credentials. Unlike the existing `captions.download` Data API v3 endpoint, which
  only ever succeeds for videos the authenticated identity owns, this works for arbitrary public
  videos.
- `TranscriptFetcher::fetch(string $input, ?string $language = null): TranscriptResult` - one
  `yt-dlp` metadata dump plus one HTTP request for a single selected caption track. No audio or
  video is ever downloaded.
- `TranscriptResult` DTO (`videoId`, `title`, `channel`, `durationSeconds`, `uploadDate`,
  `thumbnailUrl`, `language`, `languageName`, `isGenerated`, `cues`).
- `CueCollection` / `Cue` with `toPlainText()`, `toSrt()`, `toVtt()`, `toArray()`, `wordCount()`
  and `characterCount()`.
- `VideoId::parse()` accepts a bare video id or any of YouTube's URL shapes (`watch?v=`,
  `youtu.be`, `/shorts/`, `/embed/`, `/live/`, `m.`/`music.` hosts).
- New `transcript` block in `config/youtube.php` (`binary`, `js_runtime`, `process_timeout`,
  `http_timeout`, `max_duration`, `preferred_languages`), each overridable via
  `YOUTUBE_YTDLP_BINARY`, `YOUTUBE_YTDLP_JS_RUNTIME`, `YOUTUBE_YTDLP_TIMEOUT`,
  `YOUTUBE_TRANSCRIPT_HTTP_TIMEOUT`, `YOUTUBE_TRANSCRIPT_MAX_DURATION`.
- New exceptions under `Ekstremedia\LaravelYouTube\Exceptions\Transcript`: `InvalidVideoUrl`,
  `VideoUnavailable`, `NoCaptionsAvailable`, `RateLimited`, `YtDlpUnavailable`, `YtDlpFailed`.

### Requirements

- **New runtime prerequisites, not installed by Composer**: the [`yt-dlp`](https://github.com/yt-dlp/yt-dlp)
  binary, and a JavaScript runtime (`node` recommended - this package passes it explicitly as
  `--js-runtimes node`, since yt-dlp does not enable it by default). Only needed if you use the new
  transcript feature; existing OAuth-based functionality is unaffected.

## [1.0.0](https://github.com/ekstremedia/laravel-youtube/releases/tag/v1.0.0) - 2025-11-12

### Added

- **OAuth2 Authentication**: Complete OAuth2 flow with automatic token refresh and encryption
- **Video Management**: Upload, update, delete videos with comprehensive metadata support
- **Extended Upload Metadata**: License selection, audio language, location coordinates, recording dates, scheduled publishing
- **Playlist Management**: Create, update, delete playlists and manage video additions/removals
- **Caption Management**: Upload, update, delete, and download captions in multiple formats (SRT, VTT, etc.)
- **Channel Operations**: Retrieve channel information and statistics
- **Token Management**: Automatic token refresh, expiration handling, and multi-channel support
- **Single-User Mode**: Optimized for single-user/single-channel scenarios (default user_id = null)
- **Multi-User Support**: Extensible for multi-user applications with user_id context
- **Chunked Uploads**: Automatic chunked uploads for large video files (configurable chunk size)
- **Progress Tracking**: Callback support for upload progress monitoring
- **Rate Limiting**: Built-in rate limiting (60 req/min, 3000 req/hour)
- **Beautiful Admin Panel**: Dark purple themed authorization interface
- **Database Models**: YouTubeToken and YouTubeVideo models with comprehensive scopes and relationships
- **Artisan Commands**: Token refresh and cleanup commands
- **Comprehensive Testing**: 78 test cases with Pest PHP covering all features
- **Security Features**: Token encryption, CSRF protection, mass assignment protection, input validation
- **Extensive Documentation**: Complete API reference (1000+ lines), detailed README (770+ lines), and AI assistance guide

### Framework Support

- Laravel 11.x and 12.x
- PHP 8.2 and 8.3
- Google API Client 2.15+

### Testing

- 78 passing tests with 271 assertions
- PHPStan static analysis at max level
- Laravel Pint code formatting
- Feature tests for OAuth, uploads, playlists, captions
- Security tests for CSRF, validation, authorization
- Unit tests for configuration and models

### Security

- All OAuth tokens encrypted at rest using Laravel's Crypt facade
- Tokens hidden in model serialization
- CSRF protection on OAuth flow with state parameter validation
- Rate limiting on all API endpoints
- Mass assignment protection on models
- Comprehensive input validation for all metadata
- File type and size validation for uploads

## [v1.1.0 - First version released](https://github.com/ekstremedia/laravel-youtube/compare/v1.0.0...v1.1.0 - First version released) - 2025-11-12

First stable version of Laravel Youtube upload package
