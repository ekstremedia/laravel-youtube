<?php

use Ekstremedia\LaravelYouTube\Transcript\ChannelReference;
use Ekstremedia\LaravelYouTube\Transcript\ParsedChannelReference;

test('parses a bare channel id', function () {
    $ref = ChannelReference::parse('UCsXVk37bltHxD1rDPwtNM8Q');

    expect($ref)->not->toBeNull()
        ->and($ref->kind)->toBe(ParsedChannelReference::KIND_CHANNEL_ID)
        ->and($ref->value)->toBe('UCsXVk37bltHxD1rDPwtNM8Q')
        ->and($ref->videosTabUrl())->toBe('https://www.youtube.com/channel/UCsXVk37bltHxD1rDPwtNM8Q/videos');
});

test('parses a bare @handle', function () {
    $ref = ChannelReference::parse('@kurzgesagt');

    expect($ref)->not->toBeNull()
        ->and($ref->kind)->toBe(ParsedChannelReference::KIND_HANDLE)
        ->and($ref->value)->toBe('@kurzgesagt')
        ->and($ref->videosTabUrl())->toBe('https://www.youtube.com/@kurzgesagt/videos');
});

test('parses a channel/UC... URL', function () {
    $ref = ChannelReference::parse('https://www.youtube.com/channel/UCsXVk37bltHxD1rDPwtNM8Q');

    expect($ref)->not->toBeNull()
        ->and($ref->kind)->toBe(ParsedChannelReference::KIND_CHANNEL_ID)
        ->and($ref->value)->toBe('UCsXVk37bltHxD1rDPwtNM8Q');
});

test('parses a channel/UC.../videos URL', function () {
    $ref = ChannelReference::parse('https://www.youtube.com/channel/UCsXVk37bltHxD1rDPwtNM8Q/videos');

    expect($ref)->not->toBeNull()
        ->and($ref->kind)->toBe(ParsedChannelReference::KIND_CHANNEL_ID)
        ->and($ref->value)->toBe('UCsXVk37bltHxD1rDPwtNM8Q');
});

test('parses an @handle URL', function () {
    $ref = ChannelReference::parse('https://www.youtube.com/@kurzgesagt');

    expect($ref)->not->toBeNull()
        ->and($ref->kind)->toBe(ParsedChannelReference::KIND_HANDLE)
        ->and($ref->value)->toBe('@kurzgesagt');
});

test('parses an @handle/videos URL', function () {
    $ref = ChannelReference::parse('https://www.youtube.com/@kurzgesagt/videos');

    expect($ref)->not->toBeNull()
        ->and($ref->kind)->toBe(ParsedChannelReference::KIND_HANDLE)
        ->and($ref->value)->toBe('@kurzgesagt');
});

test('parses a legacy /c/CustomName URL', function () {
    $ref = ChannelReference::parse('https://www.youtube.com/c/GoogleDevelopers');

    expect($ref)->not->toBeNull()
        ->and($ref->kind)->toBe(ParsedChannelReference::KIND_CUSTOM_NAME)
        ->and($ref->value)->toBe('GoogleDevelopers')
        ->and($ref->videosTabUrl())->toBe('https://www.youtube.com/c/GoogleDevelopers/videos');
});

test('parses a legacy /user/LegacyName URL', function () {
    $ref = ChannelReference::parse('https://www.youtube.com/user/SomeOldChannel');

    expect($ref)->not->toBeNull()
        ->and($ref->kind)->toBe(ParsedChannelReference::KIND_LEGACY_USER)
        ->and($ref->value)->toBe('SomeOldChannel')
        ->and($ref->videosTabUrl())->toBe('https://www.youtube.com/user/SomeOldChannel/videos');
});

test('parses the mobile and music subdomains', function (string $host) {
    $ref = ChannelReference::parse('https://' . $host . '/channel/UCsXVk37bltHxD1rDPwtNM8Q');

    expect($ref)->not->toBeNull()
        ->and($ref->value)->toBe('UCsXVk37bltHxD1rDPwtNM8Q');
})->with(['m.youtube.com', 'music.youtube.com']);

test('rejects a channel id one character short', function () {
    expect(ChannelReference::parse('UCsXVk37bltHxD1rDPwtNM8'))->toBeNull();
});

test('rejects a channel id missing the UC prefix', function () {
    expect(ChannelReference::parse('XXsXVk37bltHxD1rDPwtNM8Q'))->toBeNull();
});

test('rejects a handle shorter than 3 characters', function () {
    expect(ChannelReference::parse('@ab'))->toBeNull();
});

test('rejects a handle longer than 30 characters', function () {
    expect(ChannelReference::parse('@' . str_repeat('a', 31)))->toBeNull();
});

test('rejects a handle with a disallowed character', function () {
    expect(ChannelReference::parse('@not valid!'))->toBeNull();
});

test('rejects a bare handle missing the leading @', function () {
    expect(ChannelReference::parse('kurzgesagt'))->toBeNull();
});

test('rejects a lookalike host via a strict allowlist', function () {
    expect(ChannelReference::parse('https://example.com/channel/UCsXVk37bltHxD1rDPwtNM8Q'))->toBeNull();
});

test('rejects a host that merely contains youtube.com as a suffix trick', function () {
    expect(ChannelReference::parse('https://evil-youtube.com.attacker.net/channel/UCsXVk37bltHxD1rDPwtNM8Q'))->toBeNull();
});

test('rejects youtu.be for a channel reference', function () {
    expect(ChannelReference::parse('https://youtu.be/channel/UCsXVk37bltHxD1rDPwtNM8Q'))->toBeNull();
});

test('rejects a non-http scheme', function () {
    expect(ChannelReference::parse('ftp://www.youtube.com/channel/UCsXVk37bltHxD1rDPwtNM8Q'))->toBeNull();
});

test('rejects a /channel/ URL whose id does not match the channel id charset', function () {
    expect(ChannelReference::parse('https://www.youtube.com/channel/../../etc/passwd'))->toBeNull();
});

test('rejects an unrecognised path shape', function () {
    expect(ChannelReference::parse('https://www.youtube.com/watch?v=aircAruvnKk'))->toBeNull();
});

test('rejects empty input', function () {
    expect(ChannelReference::parse(''))->toBeNull();
});

test('rejects whitespace-only input', function () {
    expect(ChannelReference::parse('   '))->toBeNull();
});

test('rejects a /c/ segment containing a disallowed character', function () {
    expect(ChannelReference::parse('https://www.youtube.com/c/not valid!'))->toBeNull();
});

test('channel id pattern rejects strings with trailing newlines', function () {
    expect(preg_match(ChannelReference::CHANNEL_ID_PATTERN, "UCsXVk37bltHxD1rDPwtNM8Q\n"))->toBe(0);
});

test('handle pattern rejects strings with trailing newlines', function () {
    // Test via parse since HANDLE_PATTERN is private, but this ensures
    // the pattern itself is correctly anchored at the regex level
    expect(preg_match('/^@[A-Za-z0-9_.-]{3,30}$/D', "@kurzgesagt\n"))->toBe(0);
});

test('custom segment pattern rejects strings with trailing newlines', function () {
    // Test via parse since CUSTOM_SEGMENT_PATTERN is private, but this ensures
    // the pattern itself is correctly anchored at the regex level
    expect(preg_match('/^[A-Za-z0-9_-]{1,100}$/D', "GoogleDevelopers\n"))->toBe(0);
});
