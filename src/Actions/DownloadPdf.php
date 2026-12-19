<?php

namespace KareliaLabs\PdfGenerator\Actions;

use Exception;
use KareliaLabs\PdfGenerator\Document;
use KareliaLabs\PdfGenerator\Pdf;
use KareliaLabs\PdfGenerator\Settings;
use Statamic\Actions\Action;
use Statamic\Contracts\Entries\Entry;
use Throwable;

/**
 * Download PDF, in the entry listing and in the actions menu on an entry's
 * page. Drafts can be downloaded too: this is the Control Panel. Anyone who
 * may view the entry may download it.
 */
class DownloadPdf extends Action
{
    protected $confirm = false;

    protected $icon = 'pdf';

    private ?Document $document = null;

    public static function title()
    {
        return __('Download PDF');
    }

    public function visibleTo($item)
    {
        return $item instanceof Entry && Settings::collection($item->collectionHandle()) !== null;
    }

    public function visibleToBulk($items)
    {
        return false;
    }

    public function authorize($user, $item)
    {
        return $user->can('view', $item);
    }

    public function run($items, $values)
    {
        // Statamic only checks permissions when an action runs, so the rest is checked here.
        if ($items->count() !== 1) {
            throw new Exception(__('Choose one entry to download as a PDF.'));
        }

        $entry = $items->first();

        if (! $this->visibleTo($entry)) {
            throw new Exception(__('PDFs are not switched on for this collection.'));
        }

        try {
            $this->document = Pdf::entry($entry);
        } catch (Throwable $e) {
            report($e);

            throw new Exception(__('The PDF could not be made: :error', ['error' => $e->getMessage()]));
        }
    }

    public function download($items, $values)
    {
        return $this->document?->download() ?? false;
    }
}
