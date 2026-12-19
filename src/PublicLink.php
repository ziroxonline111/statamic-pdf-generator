<?php

namespace KareliaLabs\PdfGenerator;

use Statamic\Auth\Protect\Protection;
use Statamic\Contracts\Entries\Entry;

/**
 * Decides whether visitors may open the PDF of an entry. The public route and
 * the pdf_generator tag both ask here, so a hidden link is never the only
 * protection.
 */
class PublicLink
{
    public static function allows(mixed $entry): bool
    {
        if (! $entry instanceof Entry) {
            return false;
        }

        $settings = Settings::collection($entry->collectionHandle());

        return $settings !== null
            && $settings['public']
            // Not a draft, not scheduled and not expired.
            && $entry->status() === 'published'
            && ! $entry->private()
            // Only entries that have a page of their own on the site.
            && $entry->url() !== null
            // Not behind a password or a login, nor behind the site-wide default protection.
            && app(Protection::class)->setData($entry)->scheme() === null;
    }

    public static function url(Entry $entry, bool $download = false): string
    {
        return route('statamic.pdf-generator.entry', array_filter([
            'id' => $entry->id(),
            'download' => $download ? 1 : null,
        ]));
    }
}
