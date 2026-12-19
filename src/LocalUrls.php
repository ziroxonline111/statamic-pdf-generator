<?php

namespace KareliaLabs\PdfGenerator;

use DOMAttr;
use DOMDocument;
use DOMXPath;
use Statamic\Facades\Site;
use Statamic\Facades\URL;

/**
 * Prepares the addresses in a rendered template for the PDF engine, which
 * reads files from disk and never from the network.
 *
 * - Images, stylesheets and fonts on the site itself, such as /assets/photo.jpg
 *   or https://your-site.com/fonts/inter.ttf, point at the file in public/.
 * - Links become full web addresses. Left as they are, a link like
 *   /assets/brochure.pdf would be looked up on the server's disk.
 *
 * Addresses on other hosts are left alone, and the engine does not load them.
 * Network paths, such as //host/share, are taken out of the parsed page.
 */
class LocalUrls
{
    public static function rewrite(string $html): string
    {
        $html = preg_replace_callback(
            '/(<a\b[^>]*?\shref\s*=\s*)(["\'])(.*?)\2/is',
            fn ($m) => $m[1].$m[2].self::replace($m[3], self::link(...)).$m[2],
            $html
        ) ?? $html;

        $html = preg_replace_callback(
            '/(<(?:img|link|image|input)\b[^>]*?\s(?:src|href|xlink:href)\s*=\s*)(["\'])(.*?)\2/is',
            fn ($m) => $m[1].$m[2].self::replace($m[3], self::file(...)).$m[2],
            $html
        ) ?? $html;

        $html = preg_replace_callback(
            '/(<style\b[^>]*>)(.*?)(<\/style>)/is',
            fn ($m) => $m[1].self::css($m[2]).$m[3],
            $html
        ) ?? $html;

        return preg_replace_callback(
            '/(\sstyle\s*=\s*)(["\'])(.*?)\2/is',
            fn ($m) => $m[1].$m[2].self::replace($m[3], fn ($css) => ($new = self::css($css)) === $css ? null : $new).$m[2],
            $html
        ) ?? $html;
    }

    /**
     * Takes every network path, such as //host/share or \\host\share, out of a parsed
     * page, before the engine looks any of them up. Links to //host/page become
     * https://host/page. <base> goes too, as it changes where every address leads.
     */
    public static function withoutNetworkPaths(DOMDocument $doc): void
    {
        foreach (iterator_to_array($doc->getElementsByTagName('base')) as $base) {
            $base->parentNode?->removeChild($base);
        }

        foreach (iterator_to_array((new DOMXPath($doc))->query('//@*') ?: []) as $attribute) {
            if ($attribute instanceof DOMAttr) {
                self::attributeWithoutNetworkPaths($attribute);
            }
        }

        foreach (iterator_to_array($doc->getElementsByTagName('style')) as $style) {
            $css = $style->textContent;

            if (($clean = LocalFiles::cssWithoutNetworkPaths($css)) !== $css) {
                while ($style->firstChild) {
                    $style->removeChild($style->firstChild);
                }

                $style->appendChild($doc->createTextNode($clean));
            }
        }
    }

    private static function attributeWithoutNetworkPaths(DOMAttr $attribute): void
    {
        $element = $attribute->ownerElement;
        $name = strtolower(substr((string) strrchr(':'.$attribute->nodeName, ':'), 1));
        $value = $attribute->value;

        if ($name === 'style') {
            if ($element && ($clean = LocalFiles::cssWithoutNetworkPaths($value)) !== $value) {
                $element->setAttribute($attribute->nodeName, $clean);
            }

            return;
        }

        // The engine reads background="..." as CSS: background-image: url(...).
        $network = match ($name) {
            'src', 'href' => LocalFiles::isNetworkPath($value),
            'background' => LocalFiles::isNetworkPath($value) || LocalFiles::cssWithoutNetworkPaths("url($value)") !== "url($value)",
            default => false,
        };

        if (! $network || ! $element) {
            return;
        }

        if ($name === 'href' && strtolower($element->nodeName) === 'a') {
            $value = ltrim($value);
            $element->setAttribute($attribute->nodeName, str_starts_with($value, '//') ? 'https:'.$value : '#');

            return;
        }

        $element->removeAttributeNode($attribute);
    }

    /** The file in public/ that a URL on this site points to, or null. */
    public static function file(string $url): ?string
    {
        $path = self::sitePath($url);

        // A network path is never looked up, not even to find out that it is not in public/.
        if ($path === null || LocalFiles::isNetworkPath(rawurldecode($path))) {
            return null;
        }

        $public = realpath(public_path());
        $file = $public ? realpath($public.DIRECTORY_SEPARATOR.ltrim(rawurldecode($path), '/\\')) : false;

        if ($file === false || ! is_file($file) || ! str_starts_with($file, $public.DIRECTORY_SEPARATOR)) {
            return null;
        }

        return str_replace('\\', '/', $file);
    }

    private static function link(string $href): ?string
    {
        $href = trim($href);

        if ($href === '' || str_starts_with($href, '#') || str_starts_with($href, '//') || preg_match('/^[a-z][a-z0-9+.\-]*:/i', $href)) {
            return null;
        }

        return URL::makeAbsolute('/'.ltrim($href, '/'));
    }

    private static function css(string $css): string
    {
        return preg_replace_callback(
            '/url\(\s*(["\']?)(.*?)\1\s*\)/is',
            fn ($m) => ($file = self::file(trim($m[2]))) !== null ? 'url("'.$file.'")' : $m[0],
            $css
        ) ?? $css;
    }

    /** Replaces an attribute value, keeping it exactly as written when nothing changes. */
    private static function replace(string $raw, callable $map): string
    {
        $new = $map(self::decode($raw));

        return $new === null ? $raw : htmlspecialchars($new, ENT_QUOTES, 'UTF-8');
    }

    private static function decode(string $value): string
    {
        return html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /** The path of a root-relative URL, or of a full URL on one of the site's own hosts. */
    private static function sitePath(string $url): ?string
    {
        $url = trim($url);

        if ($url === '' || str_starts_with($url, '#')) {
            return null;
        }

        $parts = parse_url(str_starts_with($url, '//') ? 'http:'.$url : $url);

        if ($parts === false) {
            return null;
        }

        if (isset($parts['scheme']) || isset($parts['host'])) {
            $scheme = strtolower($parts['scheme'] ?? '');

            if (! in_array($scheme, ['http', 'https'], true) || ! in_array(strtolower($parts['host'] ?? ''), self::hosts(), true)) {
                return null;
            }
        } elseif (! str_starts_with($url, '/')) {
            // A relative path is resolved against public/ by the engine itself.
            return null;
        }

        return $parts['path'] ?? null;
    }

    private static function hosts(): array
    {
        $urls = [config('app.url')];

        foreach (Site::all() as $site) {
            $urls[] = $site->absoluteUrl();
        }

        if (app()->bound('request')) {
            $urls[] = request()->getSchemeAndHttpHost();
        }

        return collect($urls)
            ->map(fn ($url) => strtolower((string) parse_url((string) $url, PHP_URL_HOST)))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}
