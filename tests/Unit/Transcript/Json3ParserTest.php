<?php

use Ekstremedia\LaravelYouTube\Transcript\Cue;
use Ekstremedia\LaravelYouTube\Transcript\CueCollection;
use Ekstremedia\LaravelYouTube\Transcript\Json3Parser;

function transcriptFixture(string $name): string
{
    return file_get_contents(__DIR__ . '/../../fixtures/transcript/' . $name);
}

test('manual subtitles: parses every event into a cue', function () {
    $collection = Json3Parser::parse(transcriptFixture('manual_en.json3'));

    expect($collection->cues)->toHaveCount(6);
});

test('manual subtitles: cue timing comes from tStartMs and dDurationMs', function () {
    $collection = Json3Parser::parse(transcriptFixture('manual_en.json3'));

    $first = $collection->cues[0];

    expect($first->startMs)->toBe(1200)
        ->and($first->durationMs)->toBe(2160)
        ->and($first->endMs())->toBe(3360);
});

test('manual subtitles: toPlainText collapses the embedded newline to a single space', function () {
    $collection = Json3Parser::parse(transcriptFixture('manual_en.json3'));

    $plainText = $collection->toPlainText();

    expect($plainText)->toContain('in front of the elephants')
        ->and($plainText)->not->toContain('the  elephants')
        ->and($plainText)->not->toContain("the\nelephants");
});

test('asr captions: the leading window-declaration event with no segs is dropped', function () {
    $collection = Json3Parser::parse(transcriptFixture('asr_en.json3'));

    // The very first event in the raw fixture is a window/style declaration
    // (tStartMs=0, dDurationMs=1119069, no segs). It must not become a cue.
    foreach ($collection->cues as $cue) {
        expect($cue->durationMs)->not->toBe(1119069);
    }
});

test('asr captions: rolling aAppend artefacts are skipped and produce no stray cue', function () {
    $collection = Json3Parser::parse(transcriptFixture('asr_en.json3'));

    foreach ($collection->cues as $cue) {
        expect(trim($cue->text))->not->toBe('')
            ->and($cue->text)->not->toBe("\n");
    }
});

test('asr captions: word-level segs join without doubled or missing spaces', function () {
    $collection = Json3Parser::parse(transcriptFixture('asr_en.json3'));

    $wordLevelCue = collect($collection->cues)->first(fn (Cue $cue) => $cue->startMs === 4400);

    expect($wordLevelCue)->not->toBeNull()
        ->and($wordLevelCue->text)->toBe("This is a three. It's sloppily written")
        ->and($wordLevelCue->text)->not->toContain('  ');
});

test('asr captions: produces the expected flattened cue count and no doubled text', function () {
    $collection = Json3Parser::parse(transcriptFixture('asr_en.json3'));

    expect($collection->cues)->toHaveCount(15);

    $plainText = $collection->toPlainText();

    // A doubled-text bug (failing to skip aAppend) would repeat this phrase.
    expect(substr_count($plainText, 'sloppily written'))->toBe(1);
});

test('asr captions: an event with segs but no dDurationMs does not throw', function () {
    $json = json_encode([
        'wireMagic' => 'pb3',
        'events' => [
            ['tStartMs' => 1000, 'segs' => [['utf8' => 'no duration here']]],
        ],
    ]);

    $collection = Json3Parser::parse($json);

    expect($collection->cues)->toHaveCount(1)
        ->and($collection->cues[0]->durationMs)->toBe(0)
        ->and($collection->cues[0]->text)->toBe('no duration here');
});

test('bracketed sound tokens are kept as real caption content', function () {
    $collection = Json3Parser::parse(transcriptFixture('asr_en.json3'));

    expect($collection->toPlainText())->toContain('[Music]');
});

test('toSrt emits sequence numbers, comma timing separators, and blank lines between cues', function () {
    $collection = new CueCollection([
        new Cue(1200, 2160, 'First cue'),
        new Cue(5318, 2656, 'Second cue'),
    ]);

    $srt = $collection->toSrt();

    expect($srt)->toBe(
        "1\n00:00:01,200 --> 00:00:03,360\nFirst cue\n\n2\n00:00:05,318 --> 00:00:07,974\nSecond cue\n"
    );
});

test('toVtt emits a WEBVTT header and period timing separators', function () {
    $collection = new CueCollection([
        new Cue(1200, 2160, 'First cue'),
        new Cue(5318, 2656, 'Second cue'),
    ]);

    $vtt = $collection->toVtt();

    expect($vtt)->toBe(
        "WEBVTT\n\n00:00:01.200 --> 00:00:03.360\nFirst cue\n\n00:00:05.318 --> 00:00:07.974\nSecond cue\n"
    );
});

test('wordCount and characterCount reflect the plain-text transcript', function () {
    $collection = new CueCollection([
        new Cue(0, 1000, 'three word cue'),
    ]);

    expect($collection->wordCount())->toBe(3)
        ->and($collection->characterCount())->toBe(mb_strlen('three word cue'));
});

test('toArray exposes start, duration and text for each cue', function () {
    $collection = new CueCollection([
        new Cue(1000, 2000, 'hello'),
    ]);

    expect($collection->toArray())->toBe([
        ['start_ms' => 1000, 'duration_ms' => 2000, 'text' => 'hello'],
    ]);
});
