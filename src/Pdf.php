<?php

namespace KareliaLabs\PdfGenerator;

use RuntimeException;
use Statamic\Contracts\Entries\Entry;
use Statamic\Contracts\Forms\Submission;
use Statamic\Facades\Site;
use Statamic\View\View;

/**
 * Makes the PDF of an entry or a form submission from an Antlers template.
 */
class Pdf
{
    public const ENTRY_TEMPLATE = 'statamic-pdf-generator::entry';

    public const SUBMISSION_TEMPLATE = 'statamic-pdf-generator::submission';

    /**
     * The template gets everything an entry's own page gets, such as
     * {{ title }}, its fields, {{ site }} and globals, plus the rows of the
     * built-in templates (see Fields::variables()).
     */
    public static function entry(Entry $entry, ?array $settings = null): Document
    {
        $settings ??= Settings::collection($entry->collectionHandle()) ?? Settings::defaults();
        $template = self::template($settings['template'], self::ENTRY_TEMPLATE);

        $html = self::inSite($entry->site(), fn () => app(View::class)
            ->template($template)
            ->layout(null)
            ->with(Fields::variables(Fields::forEntry($entry)) + ['pdf_type' => 'entry'])
            ->cascadeContent($entry)
            ->render());

        return new Document(
            app(Renderer::class)->render($html, $settings['paper'], $settings['orientation'], [
                'Title' => (string) $entry->value('title'),
                'Creator' => (string) $entry->site()->name(),
            ]),
            Document::filename($entry->slug() ?: (string) $entry->value('title'), (string) $entry->id()),
        );
    }

    /**
     * The template gets the submitted values, such as {{ name }} and
     * {{ email }}, {{ form:title }}, {{ date }} and {{ id }}, plus the rows
     * of the built-in templates. Values come from visitors: write them as
     * {{ name | sanitize }} in your own templates.
     */
    public static function submission(Submission $submission, ?array $settings = null): Document
    {
        $form = $submission->form();
        $settings ??= Settings::form($form->handle()) ?? Settings::defaults();
        $template = self::template($settings['template'], self::SUBMISSION_TEMPLATE);
        $site = $submission->site() ?? Site::default();

        $html = self::inSite($site, fn () => app(View::class)
            ->template($template)
            ->layout(null)
            ->with(array_merge(
                $submission->toAugmentedArray(),
                Fields::variables(Fields::forSubmission($submission)),
                [
                    'id' => $submission->id(),
                    'date' => $submission->date(),
                    'form' => ['handle' => $form->handle(), 'title' => $form->title()],
                    'pdf_type' => 'submission',
                ],
            ))
            ->render());

        return new Document(
            app(Renderer::class)->render($html, $settings['paper'], $settings['orientation'], [
                'Title' => (string) $form->title(),
                'Creator' => (string) $site->name(),
            ]),
            Document::filename($form->handle().'-'.$submission->date()->format('Y-m-d-His'), $form->handle()),
        );
    }

    /** Whether a template exists, for the settings and the overview page. */
    public static function templateExists(?string $template): bool
    {
        return $template !== null && $template !== '' && ! str_contains($template, '..') && view()->exists($template);
    }

    private static function template(?string $configured, string $default): string
    {
        $template = $configured ?: $default;

        if ($configured !== null && str_contains($configured, '::')) {
            $template = $default;
        }

        if (! self::templateExists($template)) {
            throw new RuntimeException(__('The PDF template :template was not found in resources/views.', ['template' => $template]));
        }

        return $template;
    }

    /** Renders as the entry's or submission's own site, in its language. */
    private static function inSite($site, callable $render): string
    {
        $site = is_string($site) ? Site::get($site) : $site;
        $previous = Site::current();
        $locale = app()->getLocale();

        if (! $site || $site->handle() === $previous->handle()) {
            return $render();
        }

        Site::setCurrent($site->handle());
        app()->setLocale($site->lang());

        try {
            return $render();
        } finally {
            // As it was. A site Statamic found from the address of the request is left to be
            // found that way again, so a long-running process does not keep it for later requests.
            $byAddress = Site::findByUrl(request()->getUri()) ?? Site::default();
            Site::setCurrent($byAddress->handle() === $previous->handle() ? null : $previous->handle());
            app()->setLocale($locale);
        }
    }
}
