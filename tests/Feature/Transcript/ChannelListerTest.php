<?php

use Ekstremedia\LaravelYouTube\Exceptions\Transcript\ChannelUnavailable;
use Ekstremedia\LaravelYouTube\Exceptions\Transcript\InvalidChannelReference;
use Ekstremedia\LaravelYouTube\Exceptions\Transcript\RateLimited;
use Ekstremedia\LaravelYouTube\Exceptions\Transcript\YtDlpFailed;
use Ekstremedia\LaravelYouTube\Exceptions\Transcript\YtDlpUnavailable;
use Ekstremedia\LaravelYouTube\Transcript\ChannelLister;
use Ekstremedia\LaravelYouTube\Transcript\YtDlpProcessResult;
use Tests\Support\FakeYtDlpRunner;

function channelListingResult(array $metadata): YtDlpProcessResult
{
    return new YtDlpProcessResult(0, json_encode($metadata, JSON_THROW_ON_ERROR), '');
}

/**
 * @param  array<string, mixed>  $configOverrides
 */
function makeLister(FakeYtDlpRunner $runner, array $configOverrides = []): ChannelLister
{
    $config = array_replace(config('youtube.channel'), $configOverrides);

    return new ChannelLister($runner, $config);
}

// --- resolve(): accepted URL shapes -------------------------------------

test('resolve() accepts a bare channel id and returns identity + uploads playlist id', function () {
    $runner = FakeYtDlpRunner::returning(channelListingResult(channelMetadataFixture()));
    $lister = makeLister($runner);

    $channel = $lister->resolve('UCsXVk37bltHxD1rDPwtNM8Q');

    expect($channel->channelId)->toBe('UCsXVk37bltHxD1rDPwtNM8Q')
        ->and($channel->title)->toBe('Kurzgesagt – In a Nutshell')
        ->and($channel->thumbnailUrl)->toBe('https://yt3.googleusercontent.com/avatar-uncropped.jpg')
        ->and($channel->uploadsPlaylistId)->toBe('UUsXVk37bltHxD1rDPwtNM8Q');

    expect($runner->capturedArgv)->toBe([
        'yt-dlp',
        '-J',
        '--skip-download',
        '--flat-playlist',
        '--no-warnings',
        '--playlist-items', '1-1',
        'https://www.youtube.com/channel/UCsXVk37bltHxD1rDPwtNM8Q/videos',
    ]);
});

test('resolve() accepts a bare @handle', function () {
    $runner = FakeYtDlpRunner::returning(channelListingResult(channelMetadataFixture()));
    $lister = makeLister($runner);

    $lister->resolve('@kurzgesagt');

    expect(end($runner->capturedArgv))->toBe('https://www.youtube.com/@kurzgesagt/videos');
});

test('resolve() accepts a channel/UC.../videos URL', function () {
    $runner = FakeYtDlpRunner::returning(channelListingResult(channelMetadataFixture()));
    $lister = makeLister($runner);

    $lister->resolve('https://www.youtube.com/channel/UCsXVk37bltHxD1rDPwtNM8Q/videos');

    expect(end($runner->capturedArgv))->toBe('https://www.youtube.com/channel/UCsXVk37bltHxD1rDPwtNM8Q/videos');
});

test('resolve() accepts an @handle URL', function () {
    $runner = FakeYtDlpRunner::returning(channelListingResult(channelMetadataFixture()));
    $lister = makeLister($runner);

    $lister->resolve('https://www.youtube.com/@kurzgesagt');

    expect(end($runner->capturedArgv))->toBe('https://www.youtube.com/@kurzgesagt/videos');
});

test('resolve() accepts a legacy /c/CustomName URL', function () {
    $runner = FakeYtDlpRunner::returning(channelListingResult(channelMetadataFixture()));
    $lister = makeLister($runner);

    $lister->resolve('https://www.youtube.com/c/Kurzgesagt');

    expect(end($runner->capturedArgv))->toBe('https://www.youtube.com/c/Kurzgesagt/videos');
});

test('resolve() accepts a legacy /user/LegacyName URL', function () {
    $runner = FakeYtDlpRunner::returning(channelListingResult(channelMetadataFixture()));
    $lister = makeLister($runner);

    $lister->resolve('https://www.youtube.com/user/Kurzgesagt');

    expect(end($runner->capturedArgv))->toBe('https://www.youtube.com/user/Kurzgesagt/videos');
});

// --- resolve(): validation, never touching yt-dlp for a bad reference ---

test('resolve() throws InvalidChannelReference for a non-YouTube host and never touches yt-dlp', function () {
    $runner = FakeYtDlpRunner::returning(channelListingResult(channelMetadataFixture()));
    $lister = makeLister($runner);

    expect(fn () => $lister->resolve('https://example.com/channel/UCsXVk37bltHxD1rDPwtNM8Q'))
        ->toThrow(InvalidChannelReference::class);

    expect($runner->capturedArgv)->toBeNull();
});

test('InvalidChannelReference never echoes the raw input back into its message', function () {
    $poison = "not a channel\nInjected-Log-Line: forged";
    $runner = FakeYtDlpRunner::returning(channelListingResult(channelMetadataFixture()));
    $lister = makeLister($runner);

    try {
        $lister->resolve($poison);
        expect(false)->toBeTrue('Expected InvalidChannelReference to be thrown.');
    } catch (InvalidChannelReference $e) {
        expect($e->getMessage())->not->toContain('Injected-Log-Line')
            ->and($e->getMessage())->not->toContain($poison);
    }
});

test('resolve() refuses a channel id yt-dlp reported that does not match the channel id shape', function () {
    $metadata = channelMetadataFixture(['channel_id' => '../../etc/passwd']);
    $runner = FakeYtDlpRunner::returning(channelListingResult($metadata));
    $lister = makeLister($runner);

    expect(fn () => $lister->resolve('@kurzgesagt'))
        ->toThrow(YtDlpFailed::class);
});

// --- resolve(): process failure mapping ----------------------------------

test('resolve() maps a 429 in yt-dlp stderr to RateLimited', function () {
    $runner = FakeYtDlpRunner::returning(new YtDlpProcessResult(
        1,
        '',
        'ERROR: [youtube:tab] Unable to download webpage: HTTP Error 429: Too Many Requests',
    ));
    $lister = makeLister($runner);

    expect(fn () => $lister->resolve('@kurzgesagt'))->toThrow(RateLimited::class);
});

test('resolve() maps a 404 / "not found" in yt-dlp stderr to ChannelUnavailable', function () {
    $runner = FakeYtDlpRunner::returning(new YtDlpProcessResult(
        1,
        '',
        "ERROR: [youtube:tab] @does-not-exist: Unable to download API page: HTTP Error 404: Not Found\nYouTube said: ERROR - Requested entity was not found.",
    ));
    $lister = makeLister($runner);

    expect(fn () => $lister->resolve('@does-not-exist'))->toThrow(ChannelUnavailable::class);
});

test('resolve() maps an unrecognised non-zero yt-dlp exit to YtDlpFailed', function () {
    $runner = FakeYtDlpRunner::returning(new YtDlpProcessResult(2, '', 'some unrelated internal failure'));
    $lister = makeLister($runner);

    expect(fn () => $lister->resolve('@kurzgesagt'))->toThrow(YtDlpFailed::class);
});

test('resolve() maps a missing yt-dlp binary to YtDlpUnavailable', function () {
    $runner = FakeYtDlpRunner::unavailable();
    $lister = makeLister($runner);

    expect(fn () => $lister->resolve('@kurzgesagt'))->toThrow(YtDlpUnavailable::class);
});

// --- listUploads(): validation -------------------------------------------

test('listUploads() throws InvalidChannelReference for a malformed channel id and never touches yt-dlp', function () {
    $runner = FakeYtDlpRunner::returning(channelListingResult(channelMetadataFixture()));
    $lister = makeLister($runner);

    expect(fn () => $lister->listUploads('not-a-channel-id'))
        ->toThrow(InvalidChannelReference::class);

    expect($runner->capturedArgv)->toBeNull();
});

test('listUploads() rejects a handle - it only accepts an already-resolved channel id', function () {
    $runner = FakeYtDlpRunner::returning(channelListingResult(channelMetadataFixture()));
    $lister = makeLister($runner);

    expect(fn () => $lister->listUploads('@kurzgesagt'))
        ->toThrow(InvalidChannelReference::class);
});

// --- listUploads(): single page ------------------------------------------

test('listUploads() lists a single page of uploads, one spawn, against the uploads playlist', function () {
    $page = [
        'entries' => [
            ['id' => 'aaaaaaaaaaa', 'title' => 'Video A', 'duration' => 100, 'view_count' => 10],
            ['id' => 'bbbbbbbbbbb', 'title' => 'Video B', 'duration' => 200, 'view_count' => 20],
        ],
    ];
    $runner = FakeYtDlpRunner::returning(channelListingResult($page));
    $lister = makeLister($runner, ['page_size' => 200]);

    $videos = $lister->listUploads('UCsXVk37bltHxD1rDPwtNM8Q');

    expect($videos)->toHaveCount(2)
        ->and($videos[0]->videoId)->toBe('aaaaaaaaaaa')
        ->and($videos[0]->title)->toBe('Video A')
        ->and($videos[0]->durationSeconds)->toBe(100)
        ->and($videos[0]->viewCount)->toBe(10)
        ->and($videos[1]->videoId)->toBe('bbbbbbbbbbb');

    expect($runner->callCount)->toBe(1)
        ->and($runner->capturedArgv)->toBe([
            'yt-dlp',
            '-J',
            '--skip-download',
            '--flat-playlist',
            '--no-warnings',
            '--playlist-items', '1-200',
            'https://www.youtube.com/playlist?list=UUsXVk37bltHxD1rDPwtNM8Q',
        ]);
});

test('listUploads() stops after one spawn when the first page already has fewer entries than the page size', function () {
    $page = ['entries' => [['id' => 'aaaaaaaaaaa', 'title' => 'Video A']]];
    $runner = FakeYtDlpRunner::returning(channelListingResult($page));
    $lister = makeLister($runner, ['page_size' => 50]);

    $videos = $lister->listUploads('UCsXVk37bltHxD1rDPwtNM8Q');

    expect($videos)->toHaveCount(1)
        ->and($runner->callCount)->toBe(1);
});

// --- listUploads(): paging -------------------------------------------------

test('listUploads() pages across multiple spawns and collects every video without duplicates', function () {
    $pageOne = ['entries' => [
        ['id' => 'aaaaaaaaaaa', 'title' => 'Video A'],
        ['id' => 'bbbbbbbbbbb', 'title' => 'Video B'],
    ]];
    $pageTwo = ['entries' => [
        ['id' => 'ccccccccccc', 'title' => 'Video C'],
    ]];
    $runner = FakeYtDlpRunner::sequence([
        channelListingResult($pageOne),
        channelListingResult($pageTwo),
    ]);
    $lister = makeLister($runner, ['page_size' => 2]);

    $videos = $lister->listUploads('UCsXVk37bltHxD1rDPwtNM8Q');

    expect($videos)->toHaveCount(3)
        ->and(array_map(fn ($v) => $v->videoId, $videos))->toBe(['aaaaaaaaaaa', 'bbbbbbbbbbb', 'ccccccccccc'])
        ->and($runner->callCount)->toBe(2);

    expect($runner->capturedArgvCalls[0])->toContain('1-2')
        ->and($runner->capturedArgvCalls[1])->toContain('3-4');
});

test('listUploads() stops exactly at the page returning empty entries, without an extra spawn beyond that', function () {
    // page_size (2) equals the first page's entry count, so the loop
    // cannot yet tell that was the last page from count alone - it must
    // request a second page, which comes back empty (the real,
    // measured-against-yt-dlp signal for "no more pages" - see
    // ChannelLister's class docblock), and stop there rather than
    // requesting a third.
    $pageOne = ['entries' => [
        ['id' => 'aaaaaaaaaaa', 'title' => 'Video A'],
        ['id' => 'bbbbbbbbbbb', 'title' => 'Video B'],
    ]];
    $pageTwo = ['entries' => []];
    $runner = FakeYtDlpRunner::sequence([
        channelListingResult($pageOne),
        channelListingResult($pageTwo),
    ]);
    $lister = makeLister($runner, ['page_size' => 2]);

    $videos = $lister->listUploads('UCsXVk37bltHxD1rDPwtNM8Q');

    expect($videos)->toHaveCount(2)
        ->and($runner->callCount)->toBe(2, 'the empty second page is the stop signal, but a third spawn should never happen');
});

test('listUploads() never loops forever: a hard max_pages cap bounds the number of spawns even if every page is full', function () {
    $fullPage = ['entries' => [
        ['id' => 'aaaaaaaaaaa', 'title' => 'A'],
        ['id' => 'bbbbbbbbbbb', 'title' => 'B'],
    ]];
    $runner = FakeYtDlpRunner::sequence([channelListingResult($fullPage)]);
    $lister = makeLister($runner, ['page_size' => 2, 'max_pages' => 3]);

    $videos = $lister->listUploads('UCsXVk37bltHxD1rDPwtNM8Q');

    expect($runner->callCount)->toBe(3)
        ->and($videos)->toHaveCount(2, 'every simulated page reports the same two ids, so de-duplication keeps the result at 2');
});

test('listUploads() de-duplicates a video id that appears again on a later page rather than double-counting it', function () {
    $pageOne = ['entries' => [
        ['id' => 'aaaaaaaaaaa', 'title' => 'A'],
        ['id' => 'bbbbbbbbbbb', 'title' => 'B'],
    ]];
    $pageTwo = ['entries' => [
        ['id' => 'bbbbbbbbbbb', 'title' => 'B (repeated)'],
        ['id' => 'ccccccccccc', 'title' => 'C'],
    ]];
    $runner = FakeYtDlpRunner::sequence([
        channelListingResult($pageOne),
        channelListingResult($pageTwo),
        channelListingResult(['entries' => []]),
    ]);
    $lister = makeLister($runner, ['page_size' => 2]);

    $videos = $lister->listUploads('UCsXVk37bltHxD1rDPwtNM8Q');

    expect(array_map(fn ($v) => $v->videoId, $videos))->toBe(['aaaaaaaaaaa', 'bbbbbbbbbbb', 'ccccccccccc']);
});

// --- listUploads(): process failure mapping --------------------------------

test('listUploads() maps a 429 mid-paging to RateLimited', function () {
    $pageOne = ['entries' => [
        ['id' => 'aaaaaaaaaaa', 'title' => 'A'],
        ['id' => 'bbbbbbbbbbb', 'title' => 'B'],
    ]];
    $runner = FakeYtDlpRunner::sequence([
        channelListingResult($pageOne),
        new YtDlpProcessResult(1, '', 'ERROR: HTTP Error 429: Too Many Requests'),
    ]);
    $lister = makeLister($runner, ['page_size' => 2]);

    expect(fn () => $lister->listUploads('UCsXVk37bltHxD1rDPwtNM8Q'))->toThrow(RateLimited::class);
});

// --- config wiring -----------------------------------------------------

test('the yt-dlp process is run with the configured process_timeout', function () {
    $runner = FakeYtDlpRunner::returning(channelListingResult(channelMetadataFixture()));
    $lister = makeLister($runner, ['process_timeout' => 42]);

    $lister->resolve('@kurzgesagt');

    expect($runner->capturedTimeoutSeconds)->toBe(42);
});

// --- container resolution -------------------------------------------------

test('the container resolves ChannelLister as a singleton', function () {
    $first = app(ChannelLister::class);
    $second = app(ChannelLister::class);

    expect($first)->toBeInstanceOf(ChannelLister::class)
        ->and($first)->toBe($second);
});
