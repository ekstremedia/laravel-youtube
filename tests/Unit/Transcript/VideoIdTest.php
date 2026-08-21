<?php

use Ekstremedia\LaravelYouTube\Transcript\VideoId;

test('parses a bare video id', function () {
    expect(VideoId::parse('aircAruvnKk'))->toBe('aircAruvnKk');
});

test('parses standard watch urls', function () {
    expect(VideoId::parse('https://www.youtube.com/watch?v=aircAruvnKk'))->toBe('aircAruvnKk');
});

test('parses watch urls with extra query params', function () {
    expect(VideoId::parse('https://www.youtube.com/watch?v=aircAruvnKk&t=42s&list=PLabc123'))
        ->toBe('aircAruvnKk');
});

test('parses youtu.be short links with query params', function () {
    expect(VideoId::parse('https://youtu.be/aircAruvnKk?si=abc'))->toBe('aircAruvnKk');
});

test('parses shorts urls', function () {
    expect(VideoId::parse('https://www.youtube.com/shorts/aircAruvnKk'))->toBe('aircAruvnKk');
});

test('parses embed urls', function () {
    expect(VideoId::parse('https://www.youtube.com/embed/aircAruvnKk'))->toBe('aircAruvnKk');
});

test('parses live urls', function () {
    expect(VideoId::parse('https://www.youtube.com/live/aircAruvnKk'))->toBe('aircAruvnKk');
});

test('parses the mobile subdomain', function () {
    expect(VideoId::parse('http://m.youtube.com/watch?v=aircAruvnKk'))->toBe('aircAruvnKk');
});

test('rejects a lookalike host via a strict allowlist', function () {
    expect(VideoId::parse('https://example.com/watch?v=aircAruvnKk'))->toBeNull();
});

test('rejects a host that merely contains youtube.com as a suffix trick', function () {
    expect(VideoId::parse('https://evil-youtube.com.attacker.net/watch?v=aircAruvnKk'))->toBeNull();
});

test('rejects a v parameter that is not a clean 11-character id', function () {
    expect(VideoId::parse('https://www.youtube.com/watch?v=../../etc/passwd'))->toBeNull();
});

test('rejects empty input', function () {
    expect(VideoId::parse(''))->toBeNull();
});

test('rejects whitespace-only input', function () {
    expect(VideoId::parse('   '))->toBeNull();
});

test('rejects a non-url, non-id string', function () {
    expect(VideoId::parse('not a url'))->toBeNull();
});

test('rejects an id that is one character short', function () {
    expect(VideoId::parse('aircAruvnK'))->toBeNull();
});

test('rejects an id that contains a character outside the id charset', function () {
    expect(VideoId::parse('aircAruvn!!'))->toBeNull();
});

test('rejects a non-http scheme', function () {
    expect(VideoId::parse('ftp://www.youtube.com/watch?v=aircAruvnKk'))->toBeNull();
});

test('video id pattern rejects strings with trailing newlines', function () {
    // Test the regex pattern directly (as it's used in validation without trim)
    expect(preg_match('/^[A-Za-z0-9_-]{11}$/D', "aircAruvnKk\n"))->toBe(0);
});
