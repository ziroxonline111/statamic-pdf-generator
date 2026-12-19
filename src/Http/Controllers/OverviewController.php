<?php

namespace KareliaLabs\PdfGenerator\Http\Controllers;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\File;
use Inertia\Inertia;
use KareliaLabs\PdfGenerator\Pdf;
use KareliaLabs\PdfGenerator\Renderer;
use KareliaLabs\PdfGenerator\Settings;
use Statamic\Facades\Addon;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Form;
use Statamic\Facades\User;
use Statamic\Http\Controllers\CP\CpController;
use Throwable;

/**
 * Tools > PDF Generator: which collections and forms have PDFs, with which
 * template, and a preview of each. For the people who may change the settings.
 */
class OverviewController extends CpController
{
    public function index()
    {
        $addon = $this->authorizeSettings();

        return Inertia::render('statamic-pdf-generator::Overview', [
            'settingsUrl' => $addon->settingsUrl(),
            'collections' => collect(Settings::collections())->map(fn ($row) => $this->collection($row))->values()->all(),
            'forms' => collect(Settings::forms())->map(fn ($row) => $this->form($row))->values()->all(),
            'templates' => $this->templates(),
            'publishedDefaults' => File::exists(resource_path('views/vendor/statamic-pdf-generator')),
            'engine' => [
                'dompdf' => Renderer::version(),
                'gd' => extension_loaded('gd'),
                'fontCache' => $this->fontCacheWritable(),
            ],
        ]);
    }

    /** The PDF of an entry, opened in the browser. Drafts too: this is the Control Panel. */
    public function entry(string $id)
    {
        $entry = Entry::find($id);

        abort_unless($entry && Settings::collection($entry->collectionHandle()), 404);

        if (! User::current()->can('view', $entry)) {
            throw new AuthorizationException;
        }

        return $this->preview(fn () => Pdf::entry($entry));
    }

    /** The PDF of a stored submission, as its emails get it. */
    public function submission(string $handle, string $id)
    {
        $form = Form::find($handle);
        $submission = $form && Settings::form($form->handle()) ? $form->submission($id) : null;

        abort_unless($submission, 404);

        if (! User::current()->can('view', $submission)) {
            throw new AuthorizationException;
        }

        return $this->preview(fn () => Pdf::submission($submission));
    }

    private function preview(callable $make)
    {
        try {
            return $make()->inline();
        } catch (Throwable $e) {
            report($e);

            return response(__('The PDF could not be made: :error', ['error' => $e->getMessage()]), 500)
                ->header('Content-Type', 'text/plain; charset=UTF-8')
                ->header('X-Content-Type-Options', 'nosniff');
        }
    }

    private function collection(array $row): array
    {
        $collection = Collection::find($row['handle']);
        $latest = $collection ? Entry::query()->where('collection', $collection->handle())->orderBy('date', 'desc')->first() : null;

        if ($collection && ! $collection->dated()) {
            $latest = Entry::query()->where('collection', $collection->handle())->get()->sortByDesc(fn ($entry) => $entry->lastModified())->first();
        }

        return [
            'handle' => $row['handle'],
            'title' => $collection?->title() ?? $row['handle'],
            'exists' => (bool) $collection,
            'url' => $collection?->showUrl(),
            'routed' => (bool) $collection?->route($collection->sites()->first()),
        ] + $this->common($row, Pdf::ENTRY_TEMPLATE) + [
            'public' => $row['public'],
            'preview' => $latest ? [
                'title' => (string) $latest->value('title'),
                'url' => cp_route('pdf-generator.preview.entry', $latest->id()),
            ] : null,
        ];
    }

    private function form(array $row): array
    {
        $form = Form::find($row['handle']);
        $latest = $form?->querySubmissions()->orderBy('date', 'desc')->first();

        return [
            'handle' => $row['handle'],
            'title' => $form?->title() ?? $row['handle'],
            'exists' => (bool) $form,
            'url' => $form?->showUrl(),
            'emails' => $form ? count(array_filter((array) $form->email(), fn ($email) => is_array($email))) : 0,
            'stores' => $form ? (bool) $form->store() : false,
        ] + $this->common($row, Pdf::SUBMISSION_TEMPLATE) + [
            'preview' => $latest ? [
                'title' => $latest->date()->format('Y-m-d H:i'),
                'url' => cp_route('pdf-generator.preview.submission', [$form->handle(), $latest->id()]),
            ] : null,
        ];
    }

    private function common(array $row, string $default): array
    {
        return [
            'template' => $row['template'],
            'templateFound' => Pdf::templateExists($row['template'] ?? $default),
            'paper' => Settings::PAPER[$row['paper']],
            'orientation' => __(Settings::ORIENTATION[$row['orientation']]),
        ];
    }

    /** The site's own templates, as the template picker lists them. */
    private function templates(): array
    {
        $folder = resource_path('views/'.Settings::FOLDER);

        if (! File::isDirectory($folder)) {
            return [];
        }

        return collect(File::allFiles($folder))
            ->map(fn ($file) => str_replace('\\', '/', $file->getRelativePathname()))
            ->filter(fn ($path) => str_ends_with($path, '.antlers.html') || str_ends_with($path, '.blade.php'))
            ->reject(fn ($path) => str_starts_with(basename($path), '_'))
            ->map(fn ($path) => Settings::FOLDER.'/'.preg_replace('/\.(antlers\.html|blade\.php)$/', '', $path))
            ->sort()
            ->values()
            ->all();
    }

    private function fontCacheWritable(): bool
    {
        try {
            return File::isWritable(Renderer::fontCache());
        } catch (Throwable) {
            return false;
        }
    }

    private function authorizeSettings()
    {
        $addon = Addon::get(Settings::PACKAGE);

        if (! $addon || ! User::current()?->can('editSettings', $addon)) {
            throw new AuthorizationException(__('Only people who may change the PDF Generator settings can see this page.'));
        }

        return $addon;
    }
}
