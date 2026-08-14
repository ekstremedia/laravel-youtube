<?php

namespace Ekstremedia\LaravelYouTube\Transcript;

/**
 * Picks exactly one caption track from yt-dlp's "subtitles" (manual) and
 * "automatic_captions" (ASR) maps, in this precedence:
 *
 *  a. the requested language, manual
 *  b. the first configured preferred language found, manual
 *  c. any manual track at all
 *  d. the requested language, automatic
 *  e. the first configured preferred language found, automatic
 *  f. nothing - the caller gets null and raises NoCaptionsAvailable
 *
 * At every step, a candidate is only a candidate if it actually carries
 * a "json3" format entry - yt-dlp's "subtitles" map also carries
 * non-language entries (live-chat replay, key "live_chat", ext "json")
 * that would otherwise "win" step (c) and dead-end the whole fetch. A
 * candidate without json3 is skipped, not returned, so precedence keeps
 * moving rather than committing to the first hit.
 *
 * Never (g): a machine-translated automatic-caption track. That is two
 * lossy steps away from the audio - a transcription, then a translation
 * of the transcription - and the genuine ASR track in the video's own
 * language is always available alongside it, so a translated track is
 * never selected, even if it is the literal string a caller requested.
 *
 * yt-dlp exposes a translated automatic-caption track in either of two
 * shapes, and both are excluded here:
 *
 *  - a compound key such as "en-de" (English audio, translated into
 *    German);
 *  - measured directly from a real `-J` dump (2026-08-14): far more
 *    commonly, under a perfectly normal-looking plain language key (e.g.
 *    "es", "fr", "ja") whose format URLs carry a "tlang" query parameter
 *    while "lang" stays the video's actual spoken language. Of ~160
 *    automatic_captions entries on a sample video, all but the spoken
 *    language itself and its "-orig" counterpart were this shape - the
 *    key alone does not reliably distinguish a genuine track.
 */
final class CaptionTrackSelector
{
    /**
     * Matches a compound translated-caption key: a lowercase 2-3 letter
     * source language code, a hyphen, then a lowercase 2-3 letter target
     * language code (e.g. "en-de", "en-fr").
     *
     * Deliberately does NOT match genuine language variants, which use a
     * different shape: uppercase region subtags ("de-DE", "pt-BR"),
     * numeric regions ("es-419"), Title-case script subtags ("zh-Hans",
     * "zh-Hant"), or yt-dlp's own 4-letter "-orig" marker for the
     * untranslated original ASR track ("en-orig").
     */
    private const TRANSLATED_VARIANT_PATTERN = '/^[a-z]{2,3}-[a-z]{2,3}$/';

    /**
     * "subtitles" keys that are not a language at all and must never be
     * treated as one. yt-dlp puts live-chat replay in the manual
     * "subtitles" map under this key (ext "json", no "json3"), so
     * without this exclusion a video with chat replay but no
     * preferred-language manual track would "select" live chat under
     * precedence rule (c) and then dead-end with no json3 format.
     */
    private const NON_LANGUAGE_SUBTITLE_KEYS = ['live_chat'];

    /**
     * @param  array<string, array<int, array<string, mixed>>>  $subtitles
     * @param  array<string, array<int, array<string, mixed>>>  $automaticCaptions
     * @param  array<int, string>  $preferredLanguages
     */
    public function select(
        array $subtitles,
        array $automaticCaptions,
        ?string $requestedLanguage,
        array $preferredLanguages,
    ): ?SelectedCaptionTrack {
        $subtitles = $this->withoutNonLanguageKeys($subtitles);
        $automaticCaptions = $this->withoutTranslatedVariants($automaticCaptions);

        if ($requestedLanguage !== null && $this->hasUsableTrack($subtitles, $requestedLanguage)) {
            return new SelectedCaptionTrack($requestedLanguage, false, $subtitles[$requestedLanguage]);
        }

        foreach ($preferredLanguages as $lang) {
            if ($this->hasUsableTrack($subtitles, $lang)) {
                return new SelectedCaptionTrack($lang, false, $subtitles[$lang]);
            }
        }

        foreach ($subtitles as $lang => $formats) {
            if ($this->hasJson3Format($formats)) {
                return new SelectedCaptionTrack((string) $lang, false, $formats);
            }
        }

        if ($requestedLanguage !== null && $this->hasUsableTrack($automaticCaptions, $requestedLanguage)) {
            return new SelectedCaptionTrack($requestedLanguage, true, $automaticCaptions[$requestedLanguage]);
        }

        foreach ($preferredLanguages as $lang) {
            if ($this->hasUsableTrack($automaticCaptions, $lang)) {
                return new SelectedCaptionTrack($lang, true, $automaticCaptions[$lang]);
            }
        }

        return null;
    }

    /**
     * @param  array<string, array<int, array<string, mixed>>>  $tracks
     */
    private function hasUsableTrack(array $tracks, string $lang): bool
    {
        return isset($tracks[$lang]) && $this->hasJson3Format($tracks[$lang]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $formats
     */
    private function hasJson3Format(array $formats): bool
    {
        foreach ($formats as $format) {
            if (($format['ext'] ?? null) === 'json3') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, array<int, array<string, mixed>>>  $subtitles
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function withoutNonLanguageKeys(array $subtitles): array
    {
        foreach (self::NON_LANGUAGE_SUBTITLE_KEYS as $key) {
            unset($subtitles[$key]);
        }

        return $subtitles;
    }

    /**
     * @param  array<string, array<int, array<string, mixed>>>  $automaticCaptions
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function withoutTranslatedVariants(array $automaticCaptions): array
    {
        return array_filter(
            $automaticCaptions,
            fn (array $formats, string $lang): bool => ! $this->isTranslatedVariant($lang, $formats),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $formats
     */
    private function isTranslatedVariant(string $lang, array $formats): bool
    {
        if (preg_match(self::TRANSLATED_VARIANT_PATTERN, $lang) === 1) {
            return true;
        }

        foreach ($formats as $format) {
            $url = $format['url'] ?? null;

            if (! is_string($url)) {
                continue;
            }

            $query = [];
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

            if (isset($query['tlang']) && $query['tlang'] !== '') {
                return true;
            }
        }

        return false;
    }
}
