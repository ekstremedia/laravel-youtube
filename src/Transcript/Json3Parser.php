<?php

namespace Ekstremedia\LaravelYouTube\Transcript;

use JsonException;

/**
 * Flattens a YouTube "json3" timedtext document into a CueCollection.
 *
 * The json3 shape has three quirks this parser accounts for:
 *
 *  - the first event is typically a window/style declaration with no
 *    `segs` key at all, and must be skipped;
 *  - auto-generated (ASR) captions emit rolling-caption "append" events
 *    (`aAppend === 1`) whose only content is a bare "\n" - including them
 *    doubles the text;
 *  - ASR also splits a phrase across multiple `segs` entries at the word
 *    level, each already carrying its own leading space, so the segs of
 *    one event must be concatenated verbatim, never joined with a
 *    separator.
 */
final class Json3Parser
{
    /**
     * @throws JsonException
     */
    public static function parse(string $json): CueCollection
    {
        /** @var array{events?: array<int, array<string, mixed>>} $document */
        $document = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        $cues = [];

        foreach ($document['events'] ?? [] as $event) {
            if (! isset($event['segs']) || ! is_array($event['segs'])) {
                continue;
            }

            if (($event['aAppend'] ?? null) === 1) {
                continue;
            }

            $text = '';
            foreach ($event['segs'] as $seg) {
                $text .= (string) ($seg['utf8'] ?? '');
            }

            $text = trim($text);

            if ($text === '') {
                continue;
            }

            $startMs = (int) ($event['tStartMs'] ?? 0);
            $durationMs = (int) ($event['dDurationMs'] ?? 0);

            $cues[] = new Cue($startMs, $durationMs, $text);
        }

        return new CueCollection($cues);
    }
}
