<?php

use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "uses()" function to bind a different classes or traits.
|
*/

uses(
    TestCase::class,
)->in('Feature');

uses(
    TestCase::class,
)->in('Unit');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/**
 * The trimmed, signature-redacted yt-dlp `-J` metadata dump used by the
 * transcript tests, decoded to an array. Pass $overrides to shallow-merge
 * in a scenario-specific edit (e.g. a different "subtitles"/
 * "automatic_captions" map) without touching the committed fixture file.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function ytdlpMetadataFixture(array $overrides = []): array
{
    $path = __DIR__ . '/fixtures/transcript/ytdlp_metadata.json';

    /** @var array<string, mixed> $metadata */
    $metadata = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

    return array_replace($metadata, $overrides);
}

/**
 * The trimmed, signature-redacted yt-dlp `-J --flat-playlist` channel
 * listing dump used by the ChannelLister tests, decoded to an array.
 * Pass $overrides to shallow-merge in a scenario-specific edit without
 * touching the committed fixture file.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function channelMetadataFixture(array $overrides = []): array
{
    $path = __DIR__ . '/fixtures/channel/channel_metadata.json';

    /** @var array<string, mixed> $metadata */
    $metadata = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

    return array_replace($metadata, $overrides);
}
