<?php

namespace KareliaLabs\PdfGenerator;

use Statamic\Facades\Addon;

/**
 * The settings page under Tools > Addons > PDF Generator, and the rows saved on it.
 */
class Settings
{
    public const PACKAGE = 'karelialabs/statamic-pdf-generator';

    /** The folder in resources/views where the template picker looks for the site's own templates. */
    public const FOLDER = 'pdf';

    public const PAPER = ['a4' => 'A4', 'a5' => 'A5', 'letter' => 'Letter', 'legal' => 'Legal'];

    public const ORIENTATION = ['portrait' => 'Portrait', 'landscape' => 'Landscape'];

    private static ?array $rows = null;

    public static function blueprint(): array
    {
        return [
            'tabs' => [
                'main' => [
                    'sections' => [
                        [
                            'display' => __('Entries'),
                            'instructions' => __('Each collection listed here gets a Download PDF action in its entry listing and on the page of each entry. Leave Template empty for the built-in template, or pick one of your own from resources/views/pdf. Public link lets visitors open the PDF of a published entry through the pdf_generator tag.'),
                            'fields' => [
                                [
                                    'handle' => 'collections',
                                    'field' => self::grid(__('Collections'), __('Add collection'), [
                                        [
                                            'handle' => 'collection',
                                            'field' => [
                                                'type' => 'collections',
                                                'display' => __('Collection'),
                                                'mode' => 'select',
                                                'max_items' => 1,
                                                'validate' => 'required',
                                                'width' => 50,
                                            ],
                                        ],
                                        self::template(),
                                        self::paper(),
                                        self::orientation(),
                                        [
                                            'handle' => 'public',
                                            'field' => [
                                                'type' => 'toggle',
                                                'display' => __('Public link'),
                                                'instructions' => __('The built-in template shows every field that is not hidden. If entries have fields visitors should not see, give public PDFs your own template.'),
                                                'default' => false,
                                                'width' => 33,
                                            ],
                                        ],
                                    ]),
                                ],
                            ],
                        ],
                        [
                            'display' => __('Form submissions'),
                            'instructions' => __('Each form listed here gets a PDF of the submission attached to every email the form sends. If the PDF cannot be made, the email is still sent, without it, and the error is written to your site\'s log.'),
                            'fields' => [
                                [
                                    'handle' => 'forms',
                                    'field' => self::grid(__('Forms'), __('Add form'), [
                                        [
                                            'handle' => 'form',
                                            'field' => [
                                                'type' => 'form',
                                                'display' => __('Form'),
                                                'mode' => 'select',
                                                'max_items' => 1,
                                                'validate' => 'required',
                                                'width' => 50,
                                            ],
                                        ],
                                        self::template(),
                                        self::paper(),
                                        self::orientation(),
                                    ]),
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    /** The settings for a collection, or null when it has no PDFs. */
    public static function collection(?string $handle): ?array
    {
        return $handle === null ? null : (self::rows()['collections'][$handle] ?? null);
    }

    /** The settings for a form, or null when its emails get no PDF. */
    public static function form(?string $handle): ?array
    {
        return $handle === null ? null : (self::rows()['forms'][$handle] ?? null);
    }

    public static function collections(): array
    {
        return self::rows()['collections'];
    }

    public static function forms(): array
    {
        return self::rows()['forms'];
    }

    /** What a collection or form without its own row uses, for example in a preview. */
    public static function defaults(): array
    {
        return ['handle' => null, 'template' => null, 'paper' => 'a4', 'orientation' => 'portrait', 'public' => false];
    }

    public static function flush(): void
    {
        self::$rows = null;
    }

    private static function rows(): array
    {
        if (self::$rows !== null) {
            return self::$rows;
        }

        // Raw values: get() would run each value through Antlers and turn it into a string.
        $settings = Addon::get(self::PACKAGE)?->settings()?->raw() ?? [];

        $read = fn (string $key, string $handle) => collect((array) ($settings[$key] ?? []))
            ->filter(fn ($row) => is_array($row))
            ->map(fn ($row) => self::normalize($row, $handle))
            ->filter(fn ($row) => $row['handle'] !== null)
            // The settings page refuses duplicates. If the file has them anyway, the first row counts.
            ->reverse()
            ->keyBy('handle')
            ->reverse()
            ->all();

        return self::$rows = [
            'collections' => $read('collections', 'collection'),
            'forms' => $read('forms', 'form'),
        ];
    }

    private static function normalize(array $row, string $key): array
    {
        $handle = self::single($row[$key] ?? null);
        $template = self::single($row['template'] ?? null);
        $paper = $row['paper'] ?? null;
        $orientation = $row['orientation'] ?? null;

        return [
            'handle' => is_string($handle) && $handle !== '' ? $handle : null,
            'template' => is_string($template) && trim($template) !== '' ? trim($template) : null,
            'paper' => is_string($paper) && isset(self::PAPER[$paper]) ? $paper : 'a4',
            'orientation' => is_string($orientation) && isset(self::ORIENTATION[$orientation]) ? $orientation : 'portrait',
            // Only an explicit yes opens PDFs to visitors.
            'public' => ($row['public'] ?? false) === true,
        ];
    }

    /** Pickers limited to one item may save a list with one value in it. */
    private static function single(mixed $value): mixed
    {
        return is_array($value) ? (array_values($value)[0] ?? null) : $value;
    }

    private static function grid(string $display, string $addRow, array $fields): array
    {
        return [
            'type' => 'grid',
            'display' => $display,
            'hide_display' => true,
            'full_width_setting' => true,
            'validate' => ['new '.Validation\OneRowEach::class],
            // One card per row, not a table: in a grid table, Statamic loads each
            // row twice, and the pickers in saved rows lose their options.
            'mode' => 'stacked',
            'add_row' => $addRow,
            'reorderable' => true,
            'fullscreen' => false,
            'fields' => $fields,
        ];
    }

    private static function template(): array
    {
        return [
            'handle' => 'template',
            'field' => [
                'type' => 'template',
                'display' => __('Template'),
                'instructions' => __('Empty uses the built-in template.'),
                'folder' => self::FOLDER,
                'width' => 50,
            ],
        ];
    }

    private static function paper(): array
    {
        return [
            'handle' => 'paper',
            'field' => [
                'type' => 'select',
                'display' => __('Paper'),
                'options' => self::PAPER,
                'default' => 'a4',
                'width' => 33,
            ],
        ];
    }

    private static function orientation(): array
    {
        return [
            'handle' => 'orientation',
            'field' => [
                'type' => 'select',
                'display' => __('Orientation'),
                'options' => array_map(fn ($label) => __($label), self::ORIENTATION),
                'default' => 'portrait',
                'width' => 33,
            ],
        ];
    }
}
