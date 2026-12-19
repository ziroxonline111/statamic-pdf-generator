<?php

namespace KareliaLabs\PdfGenerator;

use Statamic\Auth\Protect\Protection;
use Statamic\Contracts\Entries\Entry;
use Statamic\Facades\Site;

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
            // Only entries that have a page of their own on the site, and that do not
            // redirect elsewhere or to a 404 page.
            && $entry->url() !== null
            && blank($entry->value('redirect'))
            // Only entries of the site the visitor is on.
            && self::onCurrentSite($entry)
            // Not behind a password or a login, nor behind the site-wide default protection.
            && app(Protection::class)->setData($entry)->scheme() === null;
    }

    /**
     * Whether the entry belongs to the site of the current request. The PDF route
     * is not under a site's own path, so a site at /fr/ next to one at / counts
     * as the same site: they are reached at the same address. A site on another
     * domain never does.
     */
    private static function onCurrentSite(Entry $entry): bool
    {
        $current = Site::current();
        $site = $entry->site();

        return $site->handle() === $current->handle()
            || self::origin($site->absoluteUrl()) === self::origin($current->absoluteUrl());
    }

    private static function origin(string $url): string
    {
        $parts = parse_url($url) ?: [];

        return strtolower(($parts['scheme'] ?? '').'://'.($parts['host'] ?? '').(isset($parts['port']) ? ':'.$parts['port'] : ''));
    }

    public static function url(Entry $entry, bool $download = false): string
    {
        return route('statamic.pdf-generator.entry', array_filter([
            'id' => $entry->id(),
            'download' => $download ? 1 : null,
        ]));
    }
}
