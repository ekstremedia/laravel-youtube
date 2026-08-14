<?php

use Ekstremedia\LaravelYouTube\Exceptions\Transcript\InvalidVideoUrl;
use Ekstremedia\LaravelYouTube\Exceptions\Transcript\NoCaptionsAvailable;
use Ekstremedia\LaravelYouTube\Exceptions\Transcript\RateLimited;
use Ekstremedia\LaravelYouTube\Exceptions\Transcript\VideoUnavailable;
use Ekstremedia\LaravelYouTube\Exceptions\Transcript\YtDlpFailed;
use Ekstremedia\LaravelYouTube\Exceptions\Transcript\YtDlpUnavailable;
use Ekstremedia\LaravelYouTube\Facades\YouTubeTranscript;
use Ekstremedia\LaravelYouTube\Transcript\CaptionTrackSelector;
use Ekstremedia\LaravelYouTube\Transcript\TranscriptFetcher;
use Ekstremedia\LaravelYouTube\Transcript\YtDlpProcessResult;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeYtDlpRunner;

/**
 * Loads a committed json3 caption-track fixture (Phase 2's manual_en.json3
 * / asr_en.json3), for use as the faked HTTP response body of the single
 * track-download leg.
 */
function captionTrackFixture(string $name): string
{
    return file_get_contents(__DIR__ . '/../../fixtures/transcript/' . $name);
}

function metadataResult(array $metadata): YtDlpProcessResult
{
    return new YtDlpProcessResult(0, json_encode($metadata, JSON_THROW_ON_ERROR), '');
}

/**
 * @param  array<string, mixed>  $configOverrides
 */
function makeFetcher(FakeYtDlpRunner $runner, array $configOverrides = []): TranscriptFetcher
{
    $config = array_replace(config('youtube.transcript'), $configOverrides);

    return new TranscriptFetcher($runner, new CaptionTrackSelector, $config);
}

// --- InvalidVideoUrl ---------------------------------------------------

test('throws InvalidVideoUrl for a non-YouTube host and never touches yt-dlp', function () {
    $runner = FakeYtDlpRunner::returning(metadataResult(ytdlpMetadataFixture()));
    $fetcher = makeFetcher($runner);

    expect(fn () => $fetcher->fetch('https://example.com/watch?v=aircAruvnKk'))
        ->toThrow(InvalidVideoUrl::class);

    expect($runner->capturedArgv)->toBeNull();
});

test('InvalidVideoUrl never echoes the raw input back into its message', function () {
    $poison = "https://example.com/watch?v=aircAruvnKk\nInjected-Log-Line: forged";
    $runner = FakeYtDlpRunner::returning(metadataResult(ytdlpMetadataFixture()));
    $fetcher = makeFetcher($runner);

    try {
        $fetcher->fetch($poison);
        expect(false)->toBeTrue('Expected InvalidVideoUrl to be thrown.');
    } catch (InvalidVideoUrl $e) {
        expect($e->getMessage())->not->toContain('Injected-Log-Line')
            ->and($e->getMessage())->not->toContain($poison);
    }
});

// --- argv / URL construction --------------------------------------------

test('a URL carrying a list= parameter still yields a single video: --no-playlist is in the argv', function () {
    $runner = FakeYtDlpRunner::returning(metadataResult(ytdlpMetadataFixture()));
    $fetcher = makeFetcher($runner);

    Http::fake(['*' => Http::response(captionTrackFixture('manual_en.json3'), 200)]);

    $fetcher->fetch('https://www.youtube.com/watch?v=dQw4w9WgXcQ&list=PLxyz123&index=3', 'en');

    expect($runner->capturedArgv)->toBe([
        'yt-dlp',
        '--js-runtimes', 'node',
        '-J',
        '--skip-download',
        '--no-playlist',
        '--no-warnings',
        'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
    ]);
});

test('the watch URL handed to the runner is built from the validated id, not echoed from user input', function () {
    $runner = FakeYtDlpRunner::returning(metadataResult(ytdlpMetadataFixture()));
    $fetcher = makeFetcher($runner);

    Http::fake(['*' => Http::response(captionTrackFixture('manual_en.json3'), 200)]);

    $rawInput = 'https://youtu.be/dQw4w9WgXcQ?si=some-tracking-token&t=42s';

    $fetcher->fetch($rawInput, 'en');

    $handedUrl = end($runner->capturedArgv);

    expect($handedUrl)->toBe('https://www.youtube.com/watch?v=dQw4w9WgXcQ')
        ->and($handedUrl)->not->toBe($rawInput);
});

// --- selection precedence -----------------------------------------------

test('selection (a): the requested language among manual subtitles wins over everything, including automatic in the same language, with exactly one track request', function () {
    $runner = FakeYtDlpRunner::returning(metadataResult(ytdlpMetadataFixture()));
    $fetcher = makeFetcher($runner);

    Http::fake(['*' => Http::response(captionTrackFixture('manual_en.json3'), 200)]);

    $result = $fetcher->fetch('dQw4w9WgXcQ', 'en');

    expect($result->language)->toBe('en')
        ->and($result->isGenerated)->toBeFalse()
        ->and($result->languageName)->toBe('English')
        ->and($result->videoId)->toBe('dQw4w9WgXcQ')
        ->and($result->title)->not->toBe('')
        ->and($result->cues->wordCount())->toBeGreaterThan(0);

    // The load-bearing rate-limit invariant: never more than one caption
    // track request, and it must be the json3 one that was selected.
    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => str_contains($request->url(), 'fmt=json3')
        && str_contains($request->url(), 'lang=en'));
});

test('selection (b): with no requested language, the first configured preferred language found among manual subtitles wins', function () {
    $metadata = ytdlpMetadataFixture(['subtitles' => [
        'ja' => ytdlpMetadataFixture()['subtitles']['ja'],
        'en' => ytdlpMetadataFixture()['subtitles']['en'],
    ]]);
    $runner = FakeYtDlpRunner::returning(metadataResult($metadata));
    $fetcher = makeFetcher($runner, ['preferred_languages' => ['nb', 'no', 'nn', 'en']]);

    Http::fake(['*' => Http::response(captionTrackFixture('manual_en.json3'), 200)]);

    $result = $fetcher->fetch('dQw4w9WgXcQ');

    expect($result->language)->toBe('en')
        ->and($result->isGenerated)->toBeFalse();
});

test('selection (c): with no requested-language or preferred-language match, any manual track at all is used', function () {
    $runner = FakeYtDlpRunner::returning(metadataResult(ytdlpMetadataFixture()));
    $fetcher = makeFetcher($runner, ['preferred_languages' => ['xx', 'yy']]);

    Http::fake(['*' => Http::response(captionTrackFixture('manual_en.json3'), 200)]);

    $result = $fetcher->fetch('dQw4w9WgXcQ', 'zz');

    expect($result->isGenerated)->toBeFalse()
        ->and(in_array($result->language, ['en', 'de-DE', 'ja'], true))->toBeTrue();
});

test('selection (c) skips a live_chat replay entry and a manual entry with no json3 format, and continues down the list', function () {
    $metadata = ytdlpMetadataFixture(['subtitles' => [
        'live_chat' => [
            ['ext' => 'json', 'url' => 'https://www.youtube.com/api/timedtext?fmt=json', 'name' => 'Live chat'],
        ],
        'zz' => [
            ['ext' => 'vtt', 'url' => 'https://www.youtube.com/api/timedtext?fmt=vtt', 'name' => 'No json3 here'],
        ],
        'en' => ytdlpMetadataFixture()['subtitles']['en'],
    ]]);
    $runner = FakeYtDlpRunner::returning(metadataResult($metadata));
    $fetcher = makeFetcher($runner, ['preferred_languages' => ['xx']]);

    Http::fake(['*' => Http::response(captionTrackFixture('manual_en.json3'), 200)]);

    $result = $fetcher->fetch('dQw4w9WgXcQ');

    expect($result->language)->toBe('en')
        ->and($result->isGenerated)->toBeFalse();
});

test('selection (d): with no manual subtitles at all, the requested language among automatic captions is used', function () {
    $metadata = ytdlpMetadataFixture(['subtitles' => []]);
    $runner = FakeYtDlpRunner::returning(metadataResult($metadata));
    $fetcher = makeFetcher($runner);

    Http::fake(['*' => Http::response(captionTrackFixture('asr_en.json3'), 200)]);

    $result = $fetcher->fetch('dQw4w9WgXcQ', 'en');

    expect($result->language)->toBe('en')
        ->and($result->isGenerated)->toBeTrue();
});

test('selection (e): with no manual subtitles and no requested-language match, the first preferred language among automatic captions is used', function () {
    $metadata = ytdlpMetadataFixture(['subtitles' => []]);
    $runner = FakeYtDlpRunner::returning(metadataResult($metadata));
    $fetcher = makeFetcher($runner, ['preferred_languages' => ['nb', 'no', 'nn', 'en']]);

    Http::fake(['*' => Http::response(captionTrackFixture('asr_en.json3'), 200)]);

    $result = $fetcher->fetch('dQw4w9WgXcQ');

    expect($result->language)->toBe('en')
        ->and($result->isGenerated)->toBeTrue();
});

test('selection (f): nothing manual, nothing automatic in a requested or preferred language: NoCaptionsAvailable', function () {
    $metadata = ytdlpMetadataFixture(['subtitles' => [], 'automatic_captions' => []]);
    $runner = FakeYtDlpRunner::returning(metadataResult($metadata));
    $fetcher = makeFetcher($runner, ['preferred_languages' => ['xx', 'yy']]);

    Http::fake();

    expect(fn () => $fetcher->fetch('dQw4w9WgXcQ', 'zz'))
        ->toThrow(NoCaptionsAvailable::class);

    Http::assertNothingSent();
});

// --- refusing machine-translated automatic captions ----------------------

test('never falls back to a machine-translated automatic-caption track keyed with a compound code, even if requested by that exact code', function () {
    $metadata = ytdlpMetadataFixture([
        'subtitles' => [],
        'automatic_captions' => [
            'en-de' => [
                ['ext' => 'json3', 'url' => 'https://www.youtube.com/api/timedtext?lang=en&tlang=de&fmt=json3', 'name' => 'German'],
            ],
            'en-fr' => [
                ['ext' => 'json3', 'url' => 'https://www.youtube.com/api/timedtext?lang=en&tlang=fr&fmt=json3', 'name' => 'French'],
            ],
        ],
    ]);
    $runner = FakeYtDlpRunner::returning(metadataResult($metadata));
    $fetcher = makeFetcher($runner, ['preferred_languages' => ['de']]);

    expect(fn () => $fetcher->fetch('dQw4w9WgXcQ', 'en-de'))
        ->toThrow(NoCaptionsAvailable::class);
});

test('never falls back to a machine-translated automatic-caption track hidden under a plain language key (measured yt-dlp shape: tlang param)', function () {
    // The real fixture's automatic_captions "es" and "fr" entries are
    // genuine machine translations of the English ASR track: lang=en,
    // tlang=es/fr in the URL, no manual subtitle in that language.
    $metadata = ytdlpMetadataFixture(['subtitles' => []]);
    $runner = FakeYtDlpRunner::returning(metadataResult($metadata));
    $fetcher = makeFetcher($runner, ['preferred_languages' => ['es']]);

    expect(fn () => $fetcher->fetch('dQw4w9WgXcQ', 'es'))
        ->toThrow(NoCaptionsAvailable::class);
});

test('genuine language-variant automatic-caption codes are not mistaken for machine translations', function (string $code) {
    $selector = new CaptionTrackSelector;

    $track = $selector->select(
        subtitles: [],
        automaticCaptions: [
            $code => [
                ['ext' => 'json3', 'url' => 'https://www.youtube.com/api/timedtext?lang=' . $code . '&fmt=json3', 'name' => 'Test'],
            ],
        ],
        requestedLanguage: $code,
        preferredLanguages: [],
    );

    expect($track)->not->toBeNull()
        ->and($track->language)->toBe($code)
        ->and($track->isGenerated)->toBeTrue();
})->with(['de-DE', 'es-419', 'zh-Hans', 'en-orig']);

// --- rate limiting, both legs ------------------------------------------

test('maps a 429 in yt-dlp stderr to RateLimited, not YtDlpFailed', function () {
    $runner = FakeYtDlpRunner::returning(new YtDlpProcessResult(
        1,
        '',
        "ERROR: Unable to download video subtitles for 'en-de': HTTP Error 429: Too Many Requests",
    ));
    $fetcher = makeFetcher($runner);

    expect(fn () => $fetcher->fetch('dQw4w9WgXcQ'))
        ->toThrow(RateLimited::class);
});

test('maps yt-dlp\'s "not a bot" sign-in prompt to RateLimited, the same throttling condition as a 429', function () {
    $runner = FakeYtDlpRunner::returning(new YtDlpProcessResult(
        1,
        '',
        "ERROR: [youtube] dQw4w9WgXcQ: Sign in to confirm you're not a bot. This helps protect our community.",
    ));
    $fetcher = makeFetcher($runner);

    expect(fn () => $fetcher->fetch('dQw4w9WgXcQ'))
        ->toThrow(RateLimited::class);
});

test('a stray "429" substring in stderr that is not the actual rate-limit message does not misclassify as RateLimited', function () {
    $runner = FakeYtDlpRunner::returning(new YtDlpProcessResult(
        1,
        '',
        'ERROR: [youtube] some_id: unrelated failure, downloaded 429 bytes before giving up',
    ));
    $fetcher = makeFetcher($runner);

    expect(fn () => $fetcher->fetch('dQw4w9WgXcQ'))
        ->toThrow(YtDlpFailed::class);
});

test('maps a 429 on the caption-track HTTP leg to RateLimited', function () {
    $runner = FakeYtDlpRunner::returning(metadataResult(ytdlpMetadataFixture()));
    $fetcher = makeFetcher($runner);

    Http::fake(['*' => Http::response('', 429)]);

    expect(fn () => $fetcher->fetch('dQw4w9WgXcQ', 'en'))
        ->toThrow(RateLimited::class);
});

// --- other yt-dlp stderr mappings ----------------------------------------

test('maps stderr indicating the video is private or members-only to VideoUnavailable', function (string $needle) {
    $runner = FakeYtDlpRunner::returning(new YtDlpProcessResult(1, '', "ERROR: [youtube] dQw4w9WgXcQ: {$needle}"));
    $fetcher = makeFetcher($runner);

    expect(fn () => $fetcher->fetch('dQw4w9WgXcQ'))
        ->toThrow(VideoUnavailable::class);
})->with(['Private video', 'members-only']);

test('an unrecognised non-zero yt-dlp exit maps to YtDlpFailed, with stderr reachable only via stderrTail(), never getMessage()', function () {
    $runner = FakeYtDlpRunner::returning(new YtDlpProcessResult(
        2,
        '',
        "some unrelated internal failure\nwith operational detail: token=super-secret-abc123",
    ));
    $fetcher = makeFetcher($runner);

    try {
        $fetcher->fetch('dQw4w9WgXcQ');
        expect(false)->toBeTrue('Expected YtDlpFailed to be thrown.');
    } catch (YtDlpFailed $e) {
        expect($e->getMessage())->not->toContain('super-secret-abc123')
            ->and($e->stderrTail())->toContain('super-secret-abc123');
    }
});

// --- duration cap / live status -------------------------------------------

test('refuses a video longer than the configured maximum duration', function () {
    $metadata = ytdlpMetadataFixture(['duration' => 20000]);
    $runner = FakeYtDlpRunner::returning(metadataResult($metadata));
    $fetcher = makeFetcher($runner, ['max_duration' => 14400]);

    Http::fake();

    expect(fn () => $fetcher->fetch('dQw4w9WgXcQ', 'en'))
        ->toThrow(VideoUnavailable::class);

    expect($runner->capturedArgv)->not->toBeNull();
    Http::assertNothingSent();
});

test('refuses a live stream that is still in progress', function () {
    $metadata = ytdlpMetadataFixture(['is_live' => true, 'live_status' => 'is_live']);
    $runner = FakeYtDlpRunner::returning(metadataResult($metadata));
    $fetcher = makeFetcher($runner);

    Http::fake();

    expect(fn () => $fetcher->fetch('dQw4w9WgXcQ', 'en'))
        ->toThrow(VideoUnavailable::class);

    Http::assertNothingSent();
});

test('refuses a stream that has just ended (post_live), which has no transcript yet either', function () {
    $metadata = ytdlpMetadataFixture(['is_live' => false, 'live_status' => 'post_live']);
    $runner = FakeYtDlpRunner::returning(metadataResult($metadata));
    $fetcher = makeFetcher($runner);

    Http::fake();

    expect(fn () => $fetcher->fetch('dQw4w9WgXcQ', 'en'))
        ->toThrow(VideoUnavailable::class);

    Http::assertNothingSent();
});

// --- SSRF guard on the caption track URL ---------------------------------

test('refuses a caption track URL that is not on an allow-listed host', function () {
    $metadata = ytdlpMetadataFixture(['subtitles' => [
        'en' => [
            ['ext' => 'json3', 'url' => 'https://evil.example.com/steal?fmt=json3', 'name' => 'English'],
        ],
    ]]);
    $runner = FakeYtDlpRunner::returning(metadataResult($metadata));
    $fetcher = makeFetcher($runner);

    Http::fake();

    expect(fn () => $fetcher->fetch('dQw4w9WgXcQ', 'en'))
        ->toThrow(YtDlpFailed::class);

    Http::assertNothingSent();
});

test('refuses a caption track URL that is not HTTPS', function () {
    $metadata = ytdlpMetadataFixture(['subtitles' => [
        'en' => [
            ['ext' => 'json3', 'url' => 'http://www.youtube.com/api/timedtext?fmt=json3', 'name' => 'English'],
        ],
    ]]);
    $runner = FakeYtDlpRunner::returning(metadataResult($metadata));
    $fetcher = makeFetcher($runner);

    Http::fake();

    expect(fn () => $fetcher->fetch('dQw4w9WgXcQ', 'en'))
        ->toThrow(YtDlpFailed::class);

    Http::assertNothingSent();
});

test('a host merely ending in the allow-listed suffix as a lookalike is refused', function () {
    $metadata = ytdlpMetadataFixture(['subtitles' => [
        'en' => [
            ['ext' => 'json3', 'url' => 'https://evil-youtube.com.attacker.net/steal?fmt=json3', 'name' => 'English'],
        ],
    ]]);
    $runner = FakeYtDlpRunner::returning(metadataResult($metadata));
    $fetcher = makeFetcher($runner);

    Http::fake();

    expect(fn () => $fetcher->fetch('dQw4w9WgXcQ', 'en'))
        ->toThrow(YtDlpFailed::class);

    Http::assertNothingSent();
});

// --- malformed / empty caption track body ---------------------------------

test('wraps a malformed (non-JSON) caption track body as YtDlpFailed rather than leaking a raw JsonException', function () {
    $runner = FakeYtDlpRunner::returning(metadataResult(ytdlpMetadataFixture()));
    $fetcher = makeFetcher($runner);

    Http::fake(['*' => Http::response('<html>Sign in to confirm you are not a robot</html>', 200)]);

    expect(fn () => $fetcher->fetch('dQw4w9WgXcQ', 'en'))
        ->toThrow(YtDlpFailed::class);
});

test('an empty caption track (no cues) raises NoCaptionsAvailable rather than returning an empty transcript', function () {
    $runner = FakeYtDlpRunner::returning(metadataResult(ytdlpMetadataFixture()));
    $fetcher = makeFetcher($runner);

    Http::fake(['*' => Http::response(json_encode(['wireMagic' => 'pb3', 'events' => []]), 200)]);

    expect(fn () => $fetcher->fetch('dQw4w9WgXcQ', 'en'))
        ->toThrow(NoCaptionsAvailable::class);
});

// --- missing binary -------------------------------------------------------

test('maps a missing yt-dlp binary to YtDlpUnavailable', function () {
    $runner = FakeYtDlpRunner::unavailable();
    $fetcher = makeFetcher($runner);

    expect(fn () => $fetcher->fetch('dQw4w9WgXcQ'))
        ->toThrow(YtDlpUnavailable::class);
});

// --- config wiring ---------------------------------------------------------

test('the yt-dlp process is run with the configured process_timeout', function () {
    $runner = FakeYtDlpRunner::returning(metadataResult(ytdlpMetadataFixture()));
    $fetcher = makeFetcher($runner, ['process_timeout' => 42]);

    Http::fake(['*' => Http::response(captionTrackFixture('manual_en.json3'), 200)]);

    $fetcher->fetch('dQw4w9WgXcQ', 'en');

    expect($runner->capturedTimeoutSeconds)->toBe(42);
});

test('the caption-track HTTP request uses the configured http_timeout and disables redirects', function () {
    $runner = FakeYtDlpRunner::returning(metadataResult(ytdlpMetadataFixture()));
    $fetcher = makeFetcher($runner, ['http_timeout' => 17]);

    $capturedOptions = null;

    Http::fake(function ($request, $options) use (&$capturedOptions) {
        $capturedOptions = $options;

        return Http::response(captionTrackFixture('manual_en.json3'), 200);
    });

    $fetcher->fetch('dQw4w9WgXcQ', 'en');

    expect($capturedOptions['timeout'] ?? null)->toBe(17)
        ->and($capturedOptions['allow_redirects'] ?? null)->toBe(false);
});

// --- container / facade resolution -----------------------------------------

test('the container resolves TranscriptFetcher as a singleton, and the YouTubeTranscript facade resolves to it', function () {
    $first = app(TranscriptFetcher::class);
    $second = app(TranscriptFetcher::class);

    expect($first)->toBeInstanceOf(TranscriptFetcher::class)
        ->and($first)->toBe($second)
        ->and(YouTubeTranscript::getFacadeRoot())->toBe($first);
});
