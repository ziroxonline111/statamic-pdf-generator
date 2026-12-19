<?php

namespace KareliaLabs\PdfGenerator;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use KareliaLabs\PdfGenerator\Actions\DownloadPdf;
use KareliaLabs\PdfGenerator\Http\Controllers\PublicPdfController;
use KareliaLabs\PdfGenerator\Listeners\AttachSubmissionPdf;
use KareliaLabs\PdfGenerator\Tags\PdfGenerator;
use Statamic\Facades\Addon;
use Statamic\Facades\CP\Nav;
use Statamic\Providers\AddonServiceProvider;
use Statamic\Statamic;

class ServiceProvider extends AddonServiceProvider
{
    /** Public PDFs each visitor may open per minute. Making a PDF takes far more work than a page. */
    public const PUBLIC_PER_MINUTE = 30;

    protected $vite = [
        'input' => [
            'resources/js/addon.js',
            'resources/css/addon.css',
        ],
        'publicDirectory' => 'resources/dist',
    ];

    protected $routes = [
        'cp' => __DIR__.'/../routes/cp.php',
    ];

    protected $actions = [
        DownloadPdf::class,
    ];

    protected $tags = [
        PdfGenerator::class,
    ];

    // Statamic also finds this listener in src/Listeners by itself, and registers it once.
    protected $listen = [
        MessageSending::class => [
            AttachSubmissionPdf::class,
        ],
    ];

    public function bootAddon()
    {
        $this->registerSettingsBlueprint(fn () => Settings::blueprint());

        // php artisan vendor:publish --tag=statamic-pdf-generator-templates
        $this->publishes([
            __DIR__.'/../resources/views' => resource_path('views/vendor/statamic-pdf-generator'),
        ], 'statamic-pdf-generator-templates');

        RateLimiter::for('pdf-generator', fn (Request $request) => Limit::perMinute(self::PUBLIC_PER_MINUTE)->by($request->ip()));

        Statamic::pushActionRoutes(function () {
            Route::get('pdf-generator/entries/{id}', [PublicPdfController::class, 'show'])
                ->middleware('throttle:pdf-generator')
                ->name('pdf-generator.entry');
        });

        Event::listen([
            \Statamic\Events\AddonSettingsSaved::class,
            // A queue worker runs many jobs in one process. Each reads the settings afresh.
            \Illuminate\Queue\Events\JobProcessing::class,
        ], fn () => Settings::flush());

        Nav::extend(function ($nav) {
            $nav->tools(__('PDF Generator'))
                ->route('pdf-generator.index')
                ->icon('pdf')
                ->can('editSettings', [Addon::get(Settings::PACKAGE)]);
        });
    }
}
