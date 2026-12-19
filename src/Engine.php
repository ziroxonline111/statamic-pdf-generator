<?php

namespace KareliaLabs\PdfGenerator;

use Dompdf\Dompdf;

/**
 * dompdf, with every network path taken out of the page after it is parsed
 * and before anything in it is loaded. Working on the parsed page means that
 * nothing the HTML parser accepts can slip past, however it is written.
 */
class Engine extends Dompdf
{
    public function loadDOM($doc, $quirksmode = false)
    {
        LocalUrls::withoutNetworkPaths($doc);

        parent::loadDOM($doc, $quirksmode);
    }
}
