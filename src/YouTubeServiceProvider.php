<?php

namespace Ekstremedia\LaravelYouTube;

use Ekstremedia\LaravelYouTube\Console\Commands\ClearExpiredTokensCommand;
use Ekstremedia\LaravelYouTube\Console\Commands\RefreshTokensCommand;
use Ekstremedia\LaravelYouTube\Http\Middleware\YouTubeRateLimit;
use Ekstremedia\LaravelYouTube\Services\AuthService;
use Ekstremedia\LaravelYouTube\Services\TokenManager;
use Ekstremedia\LaravelYouTube\Services\YouTubeService;
use Ekstremedia\LaravelYouTube\Transcript\CaptionTrackSelector;
use Ekstremedia\LaravelYouTube\Transcript\ChannelLister;
use Ekstremedia\LaravelYouTube\Transcript\SymfonyYtDlpRunner;
use Ekstremedia\LaravelYouTube\Transcript\TranscriptFetcher;
use Ekstremedia\LaravelYouTube\Transcript\YtDlpRunner;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;

class YouTubeServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        // Merge configuration
        $this->mergeConfigFrom(
            __DIR__ . '/../config/youtube.php',
            'youtube'
        );

        // Register the main YouTube service as a singleton
        $this->app->singleton(YouTubeService::class, function ($app) {
            return new YouTubeService(
                $app->make(TokenManager::class),
                $app->make(AuthService::class),
                $app['config']['youtube']
            );
        });

        // Register the token manager as a singleton
        $this->app->singleton(TokenManager::class, function ($app) {
            return new TokenManager(
                $app['config']['youtube.storage'],
                $app['cache'],
                $app['db']
            );
        });

        // Register the auth service as a singleton
        $this->app->singleton(AuthService::class, function ($app) {
            return new AuthService(
                $app['config']['youtube.credentials'],
                $app['config']['youtube.scopes']
            );
        });

        // Register alias for the facade
        $this->app->alias(YouTubeService::class, 'youtube');

        // Register the OAuth-free transcript fetcher and its dependencies
        $this->app->singleton(YtDlpRunner::class, function ($app) {
            return new SymfonyYtDlpRunner(
                (string) $app['config']['youtube.transcript']['binary'],
            );
        });

        $this->app->singleton(TranscriptFetcher::class, function ($app) {
            return new TranscriptFetcher(
                $app->make(YtDlpRunner::class),
                new CaptionTrackSelector,
                $app['config']['youtube.transcript']
            );
        });

        // Register the OAuth-free channel resolver/lister, sharing the
        // same YtDlpRunner seam as TranscriptFetcher.
        $this->app->singleton(ChannelLister::class, function ($app) {
            return new ChannelLister(
                $app->make(YtDlpRunner::class),
                $app['config']['youtube.channel']
            );
        });
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        // Register middleware
        $router = $this->app->make(Router::class);
        $router->aliasMiddleware('youtube.ratelimit', YouTubeRateLimit::class);

        // Publish configuration
        $this->publishes([
            __DIR__ . '/../config/youtube.php' => config_path('youtube.php'),
        ], 'youtube-config');

        // Publish migrations
        $this->publishes([
            __DIR__ . '/../database/migrations' => database_path('migrations'),
        ], 'youtube-migrations');

        // Publish views
        $this->publishes([
            __DIR__ . '/../resources/views' => resource_path('views/vendor/youtube'),
        ], 'youtube-views');

        // Load migrations
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');

        // Load views
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'youtube');

        // Load OAuth routes (youtube-authorize, youtube/auth, youtube/callback,
        // youtube/revoke). These require the SQL-backed token storage below, so
        // they only load when a consumer has explicitly opted into OAuth.
        if (config('youtube.oauth.enabled') && config('youtube.routes.enabled')) {
            $this->loadRoutesFrom(__DIR__ . '/../routes/web.php');
        }

        // Register console commands if running in console
        if ($this->app->runningInConsole()) {
            $this->commands([
                RefreshTokensCommand::class,
                ClearExpiredTokensCommand::class,
            ]);

            // Schedule token refresh, only when OAuth is opted into. Both
            // commands query the `youtube_tokens` table via a SQL connection;
            // scheduling them unconditionally breaks any consumer without one
            // (e.g. a Mongo-only app), throwing every hour on a null PDO.
            if (config('youtube.oauth.enabled')) {
                $this->app->booted(function () {
                    $schedule = $this->app->make(Schedule::class);
                    $schedule->command('youtube:refresh-tokens')->hourly();
                    $schedule->command('youtube:clear-expired-tokens')->daily();
                });
            }
        }
    }
}
