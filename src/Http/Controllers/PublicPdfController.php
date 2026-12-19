<?php

namespace KareliaLabs\PdfGenerator\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use KareliaLabs\PdfGenerator\Pdf;
use KareliaLabs\PdfGenerator\PublicLink;
use Statamic\Facades\Entry;

/**
 * The public PDF of an entry, at /!/pdf-generator/entries/{id}. Anything
 * visitors may not see, including drafts, gets the same 404 as an entry
 * that does not exist.
 */
class PublicPdfController extends Controller
{
    public function show(Request $request, string $id)
    {
        $entry = Entry::find($id);

        abort_unless(PublicLink::allows($entry), 404);

        $document = Pdf::entry($entry);

        return $request->boolean('download') ? $document->download() : $document->inline();
    }
}
