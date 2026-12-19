<?php

namespace KareliaLabs\PdfGenerator\Tags;

use KareliaLabs\PdfGenerator\Document;
use KareliaLabs\PdfGenerator\PublicLink;
use Statamic\Contracts\Entries\Entry as EntryContract;
use Statamic\Facades\Entry;
use Statamic\Fields\Value;
use Statamic\Tags\Tags;

/**
 * {{ pdf_generator:url }} is the address of the current entry's PDF, or
 * nothing when visitors may not open it.
 *
 * {{ pdf_generator }}...{{ /pdf_generator }} shows its contents only when
 * they may, with {{ url }}, {{ download_url }} and {{ filename }}.
 *
 * Both take entry="..." for another entry than the current one.
 */
class PdfGenerator extends Tags
{
    protected static $handle = 'pdf_generator';

    public function index()
    {
        $entry = $this->entry();

        if (! PublicLink::allows($entry)) {
            return '';
        }

        if (! $this->isPair) {
            return PublicLink::url($entry, $this->params->bool('download', false));
        }

        return [
            'url' => PublicLink::url($entry),
            'download_url' => PublicLink::url($entry, true),
            'filename' => Document::filename($entry->slug() ?: (string) $entry->value('title'), (string) $entry->id()),
        ];
    }

    public function url(): string
    {
        $entry = $this->entry();

        return PublicLink::allows($entry) ? PublicLink::url($entry, $this->params->bool('download', false)) : '';
    }

    private function entry(): ?EntryContract
    {
        $entry = $this->params->get(['entry', 'id']) ?? $this->context->get('id');
        $entry = $entry instanceof Value ? $entry->value() : $entry;

        if ($entry instanceof EntryContract) {
            return $entry;
        }

        return is_string($entry) && $entry !== '' ? Entry::find($entry) : null;
    }
}
