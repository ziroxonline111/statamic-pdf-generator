<?php

namespace KareliaLabs\PdfGenerator;

use Dompdf\Css\Stylesheet;
use Dompdf\Helpers;
use Dompdf\Options;

/**
 * Decides which files the PDF engine may read.
 *
 * - Network paths, such as //host/share/file and \\host\share\file, are refused
 *   before anything is opened, so the server never connects to another computer
 *   to fetch a file.
 * - An SVG is drawn only when it refers to nothing but its own content. The SVG
 *   reader opens the files an SVG names from wherever their paths lead, also
 *   outside the public folder. An SVG that cannot be read cleanly is refused too.
 * - A stylesheet that names a network path is refused as a whole: the engine
 *   looks up the paths in a stylesheet before any rule can refuse them.
 *
 * A refused file is left out of the PDF, like an image on another disk.
 */
class LocalFiles
{
    public const NETWORK = 'Files on other computers are never loaded.';

    public const REFERENCES = 'SVG files that refer to other files are not loaded.';

    public const UNREADABLE = 'SVG files that cannot be read in full are not loaded.';

    /** The engine's rules for file:// and data:// addresses. */
    public static function protocols(Options $options): array
    {
        return [
            'data://' => ['rules' => [function (string $uri): array {
                $data = @Helpers::parse_data_uri($uri);
                $reason = $data === false ? null : self::refusal((string) $data['data']);

                return [$reason === null, $reason];
            }]],
            'file://' => ['rules' => [function (string $uri) use ($options): array {
                $path = (string) preg_replace('~^file://~i', '', $uri);

                if (self::isNetworkPath($path)) {
                    return [false, self::NETWORK];
                }

                // dompdf's own check: the file is in the public folder.
                [$allowed, $message] = $options->validateLocalUri($uri);

                if (! $allowed) {
                    return [false, $message];
                }

                $reason = self::refusal((string) @file_get_contents($path));

                return [$reason === null, $reason];
            }]],
        ];
    }

    /** Why the engine may not read a file with this content, or null when it may. */
    public static function refusal(string $content): ?string
    {
        if (self::cssNamesNetworkPath($content)) {
            return self::NETWORK;
        }

        // Pictures such as JPEG and PNG are drawn by the engine itself. Anything
        // else is drawn as an SVG when it reads as XML.
        $size = @getimagesizefromstring($content);

        if ($size !== false && $size[0] > 0 && $size[1] > 0) {
            return null;
        }

        return self::svgRefusal($content);
    }

    /**
     * Whether a path or address leads to another computer: //host/…, \\host\…,
     * mixed slashes, or the same after file://. The share the site itself is
     * stored on, if any, is not another computer.
     */
    public static function isNetworkPath(string $path): bool
    {
        if (! preg_match('~^\s*(?:file:/{2})?([/\\\\]{2}.*)$~is', $path, $match)) {
            return false;
        }

        $own = self::ownShare();

        return $own === null || ! str_starts_with(self::normalize($match[1]), $own);
    }

    /**
     * CSS with every url() and @import that names a network path emptied, so that
     * nothing is loaded. CSS without one comes back exactly as it was. Comments go
     * first, as the engine removes them before it reads the addresses.
     */
    public static function cssWithoutNetworkPaths(string $css): string
    {
        if (stripos($css, 'url(') === false && stripos($css, '@import') === false) {
            return $css;
        }

        $read = (string) preg_replace('~/\*.*?\*/~s', '', $css);

        $clean = (string) preg_replace_callback(
            '/'.Stylesheet::PATTERN_CSS_URL_FN.'/isx',
            fn ($m) => self::isNetworkPath(self::cssUrl($m)) ? 'url('.$m['CSS_URL_FN_QUOTE'].$m['CSS_URL_FN_QUOTE'].')' : $m[0],
            $read
        );

        $clean = (string) preg_replace_callback(
            '/(@import\s*)'.Stylesheet::PATTERN_CSS_STRING.'/isx',
            fn ($m) => self::isNetworkPath($m['CSS_STRING_VALUE']) ? $m[1].$m['CSS_STRING_QUOTE'].$m['CSS_STRING_QUOTE'] : $m[0],
            $clean
        );

        return $clean === $read ? $css : $clean;
    }

    private static function cssNamesNetworkPath(string $css): bool
    {
        return self::cssWithoutNetworkPaths($css) !== $css;
    }

    /** The address in a url() as the engine reads it. */
    private static function cssUrl(array $match): string
    {
        return match ($match['CSS_URL_FN_QUOTE']) {
            '"' => str_replace('\\"', '"', $match['CSS_URL_FN_VALUE']),
            "'" => str_replace("\\'", "'", $match['CSS_URL_FN_VALUE']),
            default => str_replace(['\\(', '\\)'], ['(', ')'], $match['CSS_URL_FN_VALUE']),
        };
    }

    /**
     * Reads the content as the engine's SVG reader does, and refuses an SVG that
     * names anything but its own content: an href that is not data: or #fragment,
     * a url() that is not, an @import, a stylesheet instruction or an external entity.
     */
    private static function svgRefusal(string $content): ?string
    {
        $elements = 0;
        $refers = false;
        $inStyle = 0;
        $styles = '';

        $parser = xml_parser_create('utf-8');
        xml_parser_set_option($parser, XML_OPTION_CASE_FOLDING, false);

        xml_set_element_handler(
            $parser,
            function ($parser, string $name, array $attributes) use (&$elements, &$refers, &$inStyle) {
                $elements++;
                $inStyle += self::localName($name) === 'style' ? 1 : 0;

                foreach ($attributes as $attribute => $value) {
                    $value = (string) $value;

                    if ((self::localName((string) $attribute) === 'href' && ! self::ownContent($value)) || self::cssRefers($value)) {
                        $refers = true;
                    }
                }
            },
            function ($parser, string $name) use (&$inStyle) {
                $inStyle -= self::localName($name) === 'style' && $inStyle > 0 ? 1 : 0;
            }
        );

        xml_set_character_data_handler($parser, function ($parser, string $data) use (&$inStyle, &$styles) {
            $styles .= $inStyle > 0 ? $data : '';
        });

        xml_set_processing_instruction_handler($parser, function ($parser, string $target) use (&$refers) {
            $refers = $refers || strtolower($target) === 'xml-stylesheet';
        });

        xml_set_external_entity_ref_handler($parser, function () use (&$refers) {
            $refers = true;

            return true;
        });

        $read = xml_parse($parser, $content, true) === 1;

        // Not XML: the SVG reader stops before the first element as well.
        if ($elements === 0) {
            return null;
        }

        if ($refers || self::cssRefers($styles)) {
            return self::REFERENCES;
        }

        return $read ? null : self::UNREADABLE;
    }

    /** Whether CSS names something outside the SVG: @import, or a url() that is not #fragment or data:. */
    private static function cssRefers(string $css): bool
    {
        if (stripos($css, 'url(') === false && stripos($css, '@import') === false) {
            return false;
        }

        $css = (string) preg_replace('~/\*.*?\*/~s', '', $css);

        if (stripos($css, '@import') !== false) {
            return true;
        }

        preg_match_all('~url\(\s*["\']?([^"\')]*)~i', $css, $matches);

        foreach ($matches[1] as $url) {
            if (! self::ownContent(ltrim($url))) {
                return true;
            }
        }

        return false;
    }

    private static function ownContent(string $value): bool
    {
        return str_starts_with($value, '#') || str_starts_with($value, 'data:');
    }

    private static function localName(string $name): string
    {
        return strtolower(substr((string) strrchr(':'.$name, ':'), 1));
    }

    private static function ownShare(): ?string
    {
        if (! preg_match('~^[/\\\\]{2}[^/\\\\]+[/\\\\][^/\\\\]+~', base_path(), $match)) {
            return null;
        }

        return self::normalize($match[0]).'/';
    }

    private static function normalize(string $path): string
    {
        return strtolower(str_replace('\\', '/', $path));
    }
}
