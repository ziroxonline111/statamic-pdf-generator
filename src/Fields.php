<?php

namespace KareliaLabs\PdfGenerator;

use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Statamic\Contracts\Assets\Asset;
use Statamic\Contracts\Auth\User;
use Statamic\Contracts\Entries\Entry;
use Statamic\Contracts\Forms\Submission;
use Statamic\Fields\Field;
use Statamic\Fields\Fields as FieldList;
use Statamic\Fields\LabeledValue;
use Statamic\Fields\Value;
use Statamic\Forms\Fieldtypes\Banner;
use Statamic\Forms\Fieldtypes\Heading;
use Statamic\Forms\Fieldtypes\Paragraph;
use Statamic\Support\Arr;
use Stringable;

/**
 * Turns the fields of an entry or a form submission into rows of HTML for
 * the built-in templates, in the order of the blueprint, leaving empty
 * fields out.
 *
 * Entries are written by the site's editors, so their rich text and images
 * are kept. Submissions are written by visitors, so every value is escaped
 * and uploads are listed by name.
 */
class Fields
{
    /** Shown elsewhere in the built-in templates, or not content. */
    private const SKIP_HANDLES = ['title', 'slug', 'date', 'parent', 'template', 'blueprint', 'updated_by', 'updated_at', 'published', 'id', 'origin'];

    /** Fieldtypes that hold no content of their own. */
    private const SKIP_TYPES = ['section', 'spacer', 'hidden', 'revealer', 'html', 'slug', 'template', 'honeypot', 'form'];

    /** Fieldtypes that get the width of the page rather than a row in the details table. */
    private const BLOCK_TYPES = ['bard', 'markdown', 'textarea', 'assets', 'grid', 'replicator', 'table', 'code', 'group'];

    /**
     * The template variables pdf_fields (every row), pdf_hero (the first
     * image field), pdf_details (short values) and pdf_blocks (the rest).
     */
    public static function variables(array $rows): array
    {
        $hero = collect($rows)->first(fn ($row) => $row['type'] === 'assets' && str_starts_with($row['html'], '<img'));

        return [
            'pdf_fields' => $rows,
            'pdf_hero' => $hero,
            'pdf_details' => array_values(array_filter($rows, fn ($row) => ! $row['block'])),
            'pdf_blocks' => array_values(array_filter($rows, fn ($row) => $row['block'] && $row !== $hero)),
        ];
    }

    public static function forEntry(Entry $entry): array
    {
        $blueprint = $entry->blueprint();

        if (! $blueprint) {
            return [];
        }

        return $blueprint->fields()->all()
            ->reject(fn (Field $field, $handle) => in_array($handle, self::SKIP_HANDLES, true) || self::hidden($field))
            ->map(fn (Field $field, $handle) => self::row($field, $entry->augmentedValue($handle), true))
            ->filter()
            ->values()
            ->all();
    }

    public static function forSubmission(Submission $submission): array
    {
        $form = $submission->form();

        // Banners, headings and paragraphs only explain the form, as in Statamic's own emails.
        $explanations = $form->formFields()->fields()
            ->filter(fn ($field) => $field->fieldtype() instanceof Banner || $field->fieldtype() instanceof Heading || $field->fieldtype() instanceof Paragraph)
            ->keys()
            ->all();

        return $form->blueprint()->fields()->all()
            ->reject(fn (Field $field, $handle) => in_array($handle, $explanations, true) || in_array($handle, ['id', 'date', 'form'], true) || self::hidden($field))
            ->map(fn (Field $field, $handle) => self::row($field, $submission->augmentedValue($handle), false))
            ->filter()
            ->values()
            ->all();
    }

    private static function hidden(Field $field): bool
    {
        return in_array($field->type(), self::SKIP_TYPES, true)
            || in_array($field->get('visibility'), ['hidden', 'computed'], true);
    }

    private static function row(Field $field, mixed $value, bool $trusted): ?array
    {
        $html = self::html($field, $value, $trusted);

        if ($html === null || trim(strip_tags($html, '<img>')) === '') {
            return null;
        }

        return [
            'handle' => $field->handle(),
            'display' => $field->display(),
            'type' => $field->type(),
            'html' => $html,
            'block' => in_array($field->type(), self::BLOCK_TYPES, true),
        ];
    }

    /** The value of one field as HTML, or null when it is empty. */
    public static function html(Field $field, mixed $value, bool $trusted): ?string
    {
        $value = self::resolve($value);

        if ($value === null || $value === '' || $value === [] || ($value instanceof Collection && $value->isEmpty())) {
            return null;
        }

        return match ($field->type()) {
            'bard' => self::bard($field, $value, $trusted),
            'markdown' => $trusted && is_string($value) ? $value : self::text(strip_tags((string) self::label($value))),
            'textarea' => self::text((string) self::label($value)),
            'assets' => self::assets($value, $trusted),
            'grid' => self::grid($field, $value, $trusted),
            'replicator' => self::sets($field, $value, $trusted),
            'group' => self::group($field, $value, $trusted),
            'table' => self::table($value),
            'code' => '<pre>'.e(is_array($value) ? (string) ($value['code'] ?? '') : (string) $value).'</pre>',
            'link', 'video' => self::link($value),
            'date' => self::date($field, $value),
            'list' => self::items($value, '<br>'),
            default => self::items($value, ', '),
        };
    }

    private static function resolve(mixed $value): mixed
    {
        if ($value instanceof Value) {
            $value = $value->value();
        }

        // Relationship fields augment to queries.
        if (is_object($value) && method_exists($value, 'get') && (
            $value instanceof \Statamic\Contracts\Query\Builder || $value instanceof \Illuminate\Contracts\Database\Query\Builder
        )) {
            $value = $value->get();
        }

        return $value instanceof LabeledValue && $value->value() === null ? null : $value;
    }

    /** One value, or a list of them, as escaped text. */
    private static function items(mixed $value, string $separator): ?string
    {
        $items = is_iterable($value) && ! $value instanceof LabeledValue && ! (is_array($value) && Arr::isAssoc($value))
            ? collect($value)->map(fn ($item) => self::label($item))
            : collect([self::label($value)]);

        $items = $items->filter(fn ($item) => $item !== null && $item !== '');

        return $items->isEmpty() ? null : $items->map(fn ($item) => self::text($item))->implode($separator);
    }

    private static function label(mixed $item): ?string
    {
        $item = self::resolve($item);

        return match (true) {
            $item === null => null,
            $item instanceof LabeledValue => (string) ($item->label() ?? $item->value()),
            $item instanceof CarbonInterface => $item->locale(app()->getLocale())->isoFormat('LL'),
            is_bool($item) => $item ? __('Yes') : __('No'),
            is_scalar($item) => (string) $item,
            $item instanceof Entry => (string) $item->value('title'),
            $item instanceof Asset => $item->basename(),
            $item instanceof User => (string) ($item->name() ?: $item->email()),
            is_object($item) && method_exists($item, 'title') => (string) $item->title(),
            is_object($item) && method_exists($item, 'name') => (string) $item->name(),
            $item instanceof Stringable => (string) $item,
            // Checkboxes and similar fields augment to a list of value and label pairs.
            is_array($item) && ! array_is_list($item) && (array_key_exists('label', $item) || array_key_exists('value', $item)) => (string) ($item['label'] ?? $item['value'] ?? ''),
            is_iterable($item) => collect($item)
                ->map(fn ($value, $key) => ($label = self::label($value)) === null || $label === '' ? null : (is_string($key) ? "{$key}: {$label}" : $label))
                ->filter()
                ->implode(', '),
            default => null,
        };
    }

    private static function text(string $text): string
    {
        return nl2br(e($text), false);
    }

    private static function date(Field $field, mixed $value): ?string
    {
        $format = $field->get('time_enabled') ? 'LLL' : 'LL';
        $one = fn ($date) => $date instanceof CarbonInterface ? $date->locale(app()->getLocale())->isoFormat($format) : self::label($date);

        if (is_array($value) && array_key_exists('start', $value)) {
            return e(trim($one($value['start']).' – '.$one($value['end'] ?? null), ' –'));
        }

        return ($text = $one($value)) === null ? null : e($text);
    }

    private static function link(mixed $value): ?string
    {
        $url = match (true) {
            is_string($value) => $value,
            is_object($value) && method_exists($value, 'absoluteUrl') => $value->absoluteUrl(),
            is_object($value) && method_exists($value, 'url') => $value->url(),
            default => null,
        };

        if (! is_string($url) || $url === '') {
            return null;
        }

        // Only web and mail addresses become links; anything else stays text,
        // also a network path such as //host/share or /\host\share.
        if (! preg_match('~^(https?://|mailto:|/(?![/\\\\]))~i', $url)) {
            return e($url);
        }

        return '<a href="'.e($url).'">'.e($url).'</a>';
    }

    private static function assets(mixed $value, bool $trusted): ?string
    {
        $assets = $value instanceof Asset ? [$value] : collect($value)->filter(fn ($asset) => $asset instanceof Asset)->all();

        $html = collect($assets)->map(function (Asset $asset) use ($trusted) {
            if ($trusted && $asset->isImage() && ($url = $asset->url())) {
                return '<img src="'.e($url).'" alt="'.e((string) $asset->get('alt')).'">';
            }

            return '<p class="pdf-file">'.e($asset->basename()).'</p>';
        })->implode('');

        return $html === '' ? null : $html;
    }

    private static function bard(Field $field, mixed $value, bool $trusted): ?string
    {
        if (is_string($value)) {
            return $trusted ? $value : self::text(strip_tags($value));
        }

        if (! is_iterable($value)) {
            return null;
        }

        $html = collect($value)->map(function ($set) use ($field, $trusted) {
            $set = is_iterable($set) ? collect($set)->all() : [];
            $type = self::resolve($set['type'] ?? null);

            if ($type === 'text') {
                $text = (string) self::resolve($set['text'] ?? '');

                return $trusted ? $text : self::text(strip_tags($text));
            }

            return self::set($field, (string) $type, $set, $trusted);
        })->implode('');

        return $html === '' ? null : $html;
    }

    private static function sets(Field $field, mixed $value, bool $trusted): ?string
    {
        $html = collect($value)
            ->map(fn ($set) => is_iterable($set) ? collect($set)->all() : [])
            ->map(fn (array $set) => self::set($field, (string) self::resolve($set['type'] ?? ''), $set, $trusted))
            ->implode('');

        return $html === '' ? null : $html;
    }

    private static function set(Field $field, string $type, array $values, bool $trusted): string
    {
        if (self::resolve($values['enabled'] ?? true) === false) {
            return '';
        }

        $fieldtype = $field->fieldtype();
        $config = method_exists($fieldtype, 'flattenedSetsConfig') ? $fieldtype->flattenedSetsConfig()->get($type) : null;
        $fields = $config ? $fieldtype->fields($type) : null;
        $inner = $fields ? self::nested($fields, $values, $trusted) : '';

        if ($inner === '') {
            return '';
        }

        $title = $config['display'] ?? null;

        return '<div class="pdf-set">'.($title ? '<p class="pdf-set-title">'.e(__($title)).'</p>' : '').$inner.'</div>';
    }

    private static function group(Field $field, mixed $value, bool $trusted): ?string
    {
        $html = self::nested($field->fieldtype()->fields(), is_iterable($value) ? collect($value)->all() : [], $trusted);

        return $html === '' ? null : $html;
    }

    private static function grid(Field $field, mixed $value, bool $trusted): ?string
    {
        $fields = $field->fieldtype()->fields()->all()->reject(fn (Field $field) => self::hidden($field));
        $rows = collect($value)->map(fn ($row) => is_iterable($row) ? collect($row)->all() : []);

        if ($fields->isEmpty() || $rows->isEmpty()) {
            return null;
        }

        $head = $fields->map(fn (Field $field) => '<th>'.e($field->display()).'</th>')->implode('');
        $body = $rows->map(fn (array $row) => '<tr>'.$fields->map(
            fn (Field $field, $handle) => '<td>'.(self::html($field, $row[$handle] ?? null, $trusted) ?? '').'</td>'
        )->implode('').'</tr>')->implode('');

        return '<table class="pdf-grid"><thead><tr>'.$head.'</tr></thead><tbody>'.$body.'</tbody></table>';
    }

    /** The fields of a set or group as a small table of labels and values. */
    private static function nested(FieldList $fields, array $values, bool $trusted): string
    {
        $rows = $fields->all()
            ->reject(fn (Field $field) => self::hidden($field))
            ->map(fn (Field $field, $handle) => [$field, self::html($field, $values[$handle] ?? null, $trusted)])
            ->filter(fn ($pair) => $pair[1] !== null)
            ->map(fn ($pair) => '<tr><th>'.e($pair[0]->display()).'</th><td>'.$pair[1].'</td></tr>')
            ->implode('');

        return $rows === '' ? '' : '<table class="pdf-nested">'.$rows.'</table>';
    }

    private static function table(mixed $value): ?string
    {
        $rows = collect($value)
            ->map(fn ($row) => collect(is_array($row) ? ($row['cells'] ?? $row) : [])->map(fn ($cell) => '<td>'.self::text((string) self::label($cell)).'</td>')->implode(''))
            ->filter()
            ->map(fn ($cells) => '<tr>'.$cells.'</tr>')
            ->implode('');

        return $rows === '' ? null : '<table class="pdf-table">'.$rows.'</table>';
    }
}
