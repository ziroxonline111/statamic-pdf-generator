<?php

namespace KareliaLabs\PdfGenerator\Tests;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use KareliaLabs\PdfGenerator\Pdf;
use KareliaLabs\PdfGenerator\Renderer;
use PHPUnit\Framework\Attributes\Test;
use Smalot\PdfParser\Parser;

/**
 * Entries become PDFs through Antlers templates, and the engine only ever
 * reads files from the public folder.
 */
class RenderingTest extends TestCase
{
    #[Test]
    public function an_entry_becomes_a_pdf_with_its_fields_its_bard_text_and_its_images()
    {
        $this->settings([['collection' => 'trips']]);

        $document = Pdf::entry($this->trip(['days' => [
            ['day' => 'Monday', 'plan' => 'Paddle to the first island'],
        ]]));

        $this->assertStringStartsWith('%PDF-', $document->content);
        $this->assertSame('lakeland-by-canoe.pdf', $document->filename);

        $text = $this->text($document->content);

        foreach ([
            'Five days by canoe in the Lakeland',
            'Paddle from island to island across clear lakes.',
            'The Lakeland has more water than land.',
            'Day 1: Arrival at the harbour',
            'Dinner is served on the jetty.',
            'Price 890',
            'Difficulty Moderate',
            'English-speaking guide, Evening sauna',
            'Monday Paddle to the first island',
        ] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }

        // The image field and the image inside the Bard field.
        $this->assertSame(2, $this->images($document->content));
    }

    #[Test]
    public function the_template_chosen_for_the_collection_is_used()
    {
        $this->settings([['collection' => 'trips', 'template' => 'pdf/trip']]);

        $text = $this->text(Pdf::entry($this->trip())->content);

        $this->assertStringContainsString('Brochure: Five days by canoe in the Lakeland', $text);
        $this->assertStringContainsString('prices from 890 EUR', $text);
        $this->assertStringContainsString('The Lakeland has more water than land.', $text);
    }

    #[Test]
    public function a_missing_template_is_reported_by_name()
    {
        $this->settings([['collection' => 'trips', 'template' => 'pdf/gone']]);

        $this->expectExceptionMessage('The PDF template pdf/gone was not found in resources/views.');

        Pdf::entry($this->trip());
    }

    #[Test]
    public function paper_size_and_orientation_come_from_the_settings()
    {
        $this->settings([['collection' => 'trips', 'paper' => 'letter', 'orientation' => 'landscape']]);

        $page = (new Parser)->parseContent(Pdf::entry($this->trip())->content)->getPages()[0];

        $this->assertEquals([0, 0, 792, 612], array_map('round', $page->getDetails()['MediaBox']));
    }

    #[Test]
    public function the_built_in_templates_can_be_copied_into_the_site()
    {
        $target = resource_path('views/vendor/statamic-pdf-generator');
        File::deleteDirectory($target);

        try {
            $this->artisan('vendor:publish', ['--tag' => 'statamic-pdf-generator-templates'])->assertSuccessful();

            $this->assertFileExists($target.'/entry.antlers.html');
            $this->assertFileExists($target.'/submission.antlers.html');

            // The site's copy is used in place of the built-in one. Laravel looks for
            // it when the site starts, so this does what the next request would.
            File::put($target.'/entry.antlers.html', '<p>The site owns this copy: {{ title }}</p>');
            View::prependNamespace('statamic-pdf-generator', $target);
            $this->settings([['collection' => 'trips']]);

            $this->assertStringContainsString('The site owns this copy: Five days', $this->text(Pdf::entry($this->trip())->content));
        } finally {
            File::deleteDirectory($target);
        }
    }

    #[Test]
    public function nothing_is_fetched_from_another_host()
    {
        $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        stream_set_blocking($server, false);
        $address = 'http://'.stream_socket_get_name($server, false);

        $pdf = app(Renderer::class)->render(<<<HTML
            <html><head>
            <link rel="stylesheet" href="{$address}/style.css">
            <style>
                @import url("{$address}/import.css");
                @font-face { font-family: "Remote"; src: url("{$address}/font.ttf"); }
                body { font-family: "Remote", sans-serif; background: url("{$address}/background.png"); }
            </style>
            </head><body>
            <p>Still made</p>
            <img src="{$address}/photo.jpg">
            <img src="//127.0.0.1:{$this->port($address)}/protocol-relative.jpg">
            <div style="background-image: url('{$address}/inline.png')">Inline</div>
            </body></html>
            HTML);

        $this->assertFalse(@stream_socket_accept($server, 0.5), 'The PDF engine connected to another host.');
        fclose($server);

        $this->assertStringContainsString('Still made', $this->text($pdf));
        $this->assertSame(0, $this->images($pdf));
    }

    #[Test]
    public function files_outside_the_public_folder_are_never_read()
    {
        $outside = storage_path('framework/testing/pdf-generator-secret.jpg');
        File::ensureDirectoryExists(dirname($outside));
        File::copy(public_path(self::PUBLIC_FOLDER.'/photos/harbour.jpg'), $outside);

        try {
            $relative = '/../storage/framework/testing/pdf-generator-secret.jpg';
            $absolute = str_replace('\\', '/', $outside);

            $pdf = app(Renderer::class)->render(<<<HTML
                <html><body>
                <img src="file://{$absolute}">
                <img src="{$absolute}">
                <img src="{$relative}">
                <img src="..{$relative}">
                <p>Nothing outside</p>
                </body></html>
                HTML);

            $this->assertStringContainsString('Nothing outside', $this->text($pdf));
            $this->assertSame(0, $this->images($pdf));

            // The same image inside the public folder is used.
            $pdf = app(Renderer::class)->render('<img src="/'.self::PUBLIC_FOLDER.'/photos/harbour.jpg"><img src="'.url(self::PUBLIC_FOLDER.'/photos/lighthouse.jpg').'">');
            $this->assertSame(2, $this->images($pdf));
        } finally {
            File::delete($outside);
        }
    }

    #[Test]
    public function fonts_in_the_public_folder_can_be_used()
    {
        $font = public_path(self::PUBLIC_FOLDER.'/fonts/local-serif.ttf');
        File::ensureDirectoryExists(dirname($font));
        File::copy(dirname((new \ReflectionClass(\Dompdf\Dompdf::class))->getFileName(), 2).'/lib/fonts/DejaVuSerif.ttf', $font);

        $pdf = app(Renderer::class)->render(<<<'HTML'
            <html><head><style>
            @font-face { font-family: "Karelia Local"; src: url("/pdf-generator-tests/fonts/local-serif.ttf") format("truetype"); }
            body { font-family: "Karelia Local"; }
            </style></head><body><p>Set in a local font</p></body></html>
            HTML);

        $fonts = collect((new Parser)->parseContent($pdf)->getFonts())->map->getName()->implode(' ');

        $this->assertStringContainsString('DejaVuSerif', $fonts);
        $this->assertStringContainsString('Set in a local font', $this->text($pdf));
    }

    #[Test]
    public function links_stay_web_addresses_and_never_point_at_the_server_disk()
    {
        $pdf = app(Renderer::class)->render(
            '<a href="/trips/lakeland-by-canoe">Trip</a> <a href="/'.self::PUBLIC_FOLDER.'/photos/harbour.jpg">Photo</a> <a href="https://example.com/x">Away</a> <a href="mailto:hello@example.com">Mail</a>'
        );

        $this->assertStringContainsString('/URI (http://localhost/trips/lakeland-by-canoe)', $pdf);
        $this->assertStringContainsString('/URI (http://localhost/'.self::PUBLIC_FOLDER.'/photos/harbour.jpg)', $pdf);
        $this->assertStringContainsString('/URI (https://example.com/x)', $pdf);
        $this->assertStringNotContainsStringIgnoringCase('file:', $pdf);
        $this->assertStringNotContainsString(str_replace('\\', '/', public_path()), str_replace('\\', '/', $pdf));
    }

    private function port(string $address): int
    {
        return (int) parse_url($address, PHP_URL_PORT);
    }
}
