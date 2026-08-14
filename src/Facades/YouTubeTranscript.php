<?php

namespace Ekstremedia\LaravelYouTube\Facades;

use Ekstremedia\LaravelYouTube\Transcript\TranscriptFetcher;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \Ekstremedia\LaravelYouTube\Transcript\TranscriptResult fetch(string $input, ?string $language = null)
 *
 * @see TranscriptFetcher
 */
class YouTubeTranscript extends Facade
{
    /**
     * Get the registered name of the component.
     */
    protected static function getFacadeAccessor(): string
    {
        return TranscriptFetcher::class;
    }
}
