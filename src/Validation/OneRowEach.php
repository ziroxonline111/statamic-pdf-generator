<?php

namespace KareliaLabs\PdfGenerator\Validation;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Statamic\Support\Str;

/**
 * Checked when the settings are saved: each collection or form has one row,
 * and a chosen template is one the site has. A template is a path inside
 * resources/views, never outside it.
 */
class OneRowEach implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value)) {
            return;
        }

        $key = Str::afterLast($attribute, '.') === 'forms' ? 'form' : 'collection';
        $seen = [];

        foreach (array_values($value) as $i => $row) {
            if (! is_array($row)) {
                continue;
            }

            $handle = $this->single($row[$key] ?? null);

            if (is_string($handle) && $handle !== '') {
                if (isset($seen[$handle])) {
                    $fail($key === 'form'
                        ? __('The form in row :row is already listed in row :first.', ['row' => $i + 1, 'first' => $seen[$handle]])
                        : __('The collection in row :row is already listed in row :first.', ['row' => $i + 1, 'first' => $seen[$handle]]));
                }

                $seen[$handle] ??= $i + 1;
            }

            $template = $this->single($row['template'] ?? null);

            if ($template === null || $template === '') {
                continue;
            }

            if (! is_string($template) || str_contains($template, '..') || str_contains($template, '::') || ! view()->exists($template)) {
                $fail(__('Row :row: the template :template was not found in resources/views.', ['row' => $i + 1, 'template' => is_string($template) ? $template : '']));
            }
        }
    }

    private function single(mixed $value): mixed
    {
        return is_array($value) ? (array_values($value)[0] ?? null) : $value;
    }
}
