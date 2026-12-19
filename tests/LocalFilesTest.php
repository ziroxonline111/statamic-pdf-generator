<?php

namespace KareliaLabs\PdfGenerator\Tests;

use DOMDocument;
use Illuminate\Support\Facades\File;
use KareliaLabs\PdfGenerator\LocalFiles;
use KareliaLabs\PdfGenerator\LocalUrls;
use KareliaLabs\PdfGenerator\Renderer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * The engine reads no file that could lead it elsewhere: no SVG that refers to
 * other files, and nothing on another computer.
 */
class LocalFilesTest extends TestCase
{
    /** A host that never resolves, so a regression cannot reach the network. */
    private const HOST = 'unc-test.invalid';

    private const XLINK = 'xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"';

    #[Test]
    public function an_svg_that_refers_to_a_file_outside_the_public_folder_is_left_out()
    {
        $this->settings([['collection' => 'trips', 'public' => true]]);

        // The secret is next to public/, as storage/ is on a real site. The SVG reader opens
        // its images from the working directory, which is public/ under PHP-FPM, while the
        // engine checked them next to the SVG, where a harmless picture of the same name sits.
        $secret = storage_path('framework/testing/pdf-generator-secret.jpg');
        $this->jpeg($secret, 13, 11);
        $this->jpeg(public_path(self::PUBLIC_FOLDER.'/storage/framework/testing/pdf-generator-secret.jpg'), 4, 3);
        $this->putFile(
            public_path(self::PUBLIC_FOLDER.'/svg/route.svg'),
            '<svg '.self::XLINK.' width="40" height="40"><image xlink:href="../storage/framework/testing/pdf-generator-secret.jpg" width="40" height="40"/></svg>'
        );

        $entry = $this->trip(['content' => [
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Our route']]],
            ['type' => 'image', 'attrs' => ['src' => 'asset::assets::svg/route.svg', 'alt' => 'Route map']],
        ]]);

        $cwd = getcwd();
        chdir(public_path());

        try {
            $pdf = $this->get('/!/pdf-generator/entries/'.$entry->id())->assertOk()->getContent();
        } finally {
            chdir($cwd);
            File::delete($secret);
        }

        $this->assertFalse($this->hasWidth($pdf, 13), 'The picture outside the public folder was embedded.');
        $this->assertFalse($this->hasWidth($pdf, 4), 'The SVG was drawn.');
        // The refused SVG is left out like any image that cannot be loaded: its alt text shows.
        $this->assertStringContainsString('Our route', $this->text($pdf));
        $this->assertStringContainsString('Route map', $this->text($pdf));
    }

    #[Test]
    public function a_plain_svg_logo_still_renders()
    {
        $this->putFile(public_path(self::PUBLIC_FOLDER.'/svg/logo.svg'), $this->logo());

        foreach (['/'.self::PUBLIC_FOLDER.'/svg/logo.svg', url(self::PUBLIC_FOLDER.'/svg/logo.svg')] as $src) {
            $pdf = app(Renderer::class)->render('<p>Letterhead</p><img src="'.$src.'" alt="Logo missing" width="120" height="40">');

            $this->assertStringContainsString('Letterhead', $this->text($pdf));
            $this->assertStringNotContainsString('Logo missing', $this->text($pdf), $src);
            // The logo's blue, #336699, is drawn.
            $this->assertMatchesRegularExpression('~0\.200 0\.400 0\.600 rg~', $this->drawing($pdf), $src);
            // And so is the small picture inside it.
            $this->assertTrue($this->hasWidth($pdf, 3), $src);
        }
    }

    #[Test]
    #[DataProvider('svgs')]
    public function svgs_are_read_only_when_they_refer_to_nothing_but_themselves(string $svg, ?string $refusal)
    {
        $this->assertSame($refusal, LocalFiles::refusal($svg));
    }

    public static function svgs(): array
    {
        $svg = fn (string $body, string $attributes = '') => '<svg '.self::XLINK.' width="10" height="10"'.$attributes.'>'.$body.'</svg>';
        $refers = LocalFiles::REFERENCES;

        return [
            'shapes' => [$svg('<rect width="10" height="10" fill="#336699"/>'), null],
            'a gradient and a fragment' => [$svg('<defs><linearGradient id="g"/></defs><rect width="10" height="10" fill="url(#g)" style="stroke: url(#g)"/><use xlink:href="#g"/><use href="#g"/>'), null],
            'an embedded picture' => [$svg('<image href="data:image/png;base64,iVBORw0KGgo=" width="1" height="1"/>'), null],
            'a style sheet of its own' => [$svg('<style>rect { fill: url(#g); } /* url(x.svg) */</style><rect width="1" height="1"/>'), null],
            'an Illustrator file' => ["<?xml version=\"1.0\"?>\n<!DOCTYPE svg PUBLIC \"-//W3C//DTD SVG 1.1//EN\" \"http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd\" [\n<!ENTITY ns_svg \"http://www.w3.org/2000/svg\">\n]>\n<svg xmlns=\"&ns_svg;\" width=\"10\" height=\"10\"><rect width=\"1\" height=\"1\"/></svg>", null],
            'an image file' => [$svg('<image xlink:href="photo.jpg" width="1" height="1"/>'), $refers],
            'an image file by href' => [$svg('<image href="../../storage/secret.jpg" width="1" height="1"/>'), $refers],
            'an image file by absolute path' => [$svg('<image xlink:href="/etc/passwd" width="1" height="1"/>'), $refers],
            'an image file in capitals' => [$svg('<image XLINK:HREF="photo.jpg" width="1" height="1"/>'), $refers],
            'an image on the web' => [$svg('<image xlink:href="https://example.com/a.png" width="1" height="1"/>'), $refers],
            'an empty image address' => [$svg('<image xlink:href="" width="1" height="1"/>'), $refers],
            'a use of another file' => [$svg('<use xlink:href="sprite.svg#icon"/>'), $refers],
            'a filter image' => [$svg('<filter id="f"><feImage href="photo.jpg"/></filter>'), $refers],
            'a link' => [$svg('<a xlink:href="https://example.com"><rect width="1" height="1"/></a>'), $refers],
            'an entity that names the address' => ["<!DOCTYPE svg [<!ENTITY p \"../secret.jpg\">]>\n".$svg('<image xlink:href="&p;" width="1" height="1"/>'), $refers],
            'an external entity' => ["<!DOCTYPE svg [<!ENTITY e SYSTEM \"file:///etc/passwd\">]>\n".$svg('<text>&e;</text>'), $refers],
            'a style sheet import' => [$svg('<style>@import "other.css";</style>'), $refers],
            'a style sheet address' => [$svg('<style><![CDATA[rect { fill: url(other.svg#g); }]]></style>'), $refers],
            'a style attribute address' => [$svg('<rect style="fill: url(photo.jpg)"/>'), $refers],
            'an attribute address' => [$svg('<rect fill="url(other.svg#g)"/>'), $refers],
            'a style sheet instruction' => ["<?xml-stylesheet href=\"style.css\"?>\n".$svg('<rect width="1" height="1"/>'), $refers],
            'another encoding' => [mb_convert_encoding("\u{FEFF}".$svg('<image xlink:href="photo.jpg" width="1" height="1"/>'), 'UTF-16LE', 'UTF-8'), $refers],
            'cut short' => [substr($svg('<rect width="10" height="10"/><circle r="2"/>'), 0, -12), LocalFiles::UNREADABLE],
        ];
    }

    #[Test]
    public function other_files_are_read_as_before()
    {
        $font = dirname((new \ReflectionClass(\Dompdf\Dompdf::class))->getFileName(), 2).'/lib/fonts/DejaVuSans.ttf';

        $this->assertNull(LocalFiles::refusal((string) file_get_contents($this->jpeg(public_path(self::PUBLIC_FOLDER.'/photo.jpg'), 5, 5))));
        $this->assertNull(LocalFiles::refusal((string) file_get_contents($font)));
        $this->assertNull(LocalFiles::refusal('body { background: url("/assets/paper.png"); } @import url(print.css); /* //host */'));
        $this->assertNull(LocalFiles::refusal("<!-- a note -->\nbody { color: red; }"));
        $this->assertNull(LocalFiles::refusal(''));
    }

    #[Test]
    #[DataProvider('paths')]
    public function network_paths_are_recognised(string $path, bool $network)
    {
        $this->assertSame($network, LocalFiles::isNetworkPath($path));
    }

    public static function paths(): array
    {
        return [
            ['//host/share/file.png', true],
            ['\\\\host\\share\\file.png', true],
            ['/\\host\\share', true],
            ['\\/host/share', true],
            ['  //host/share', true],
            ['file:////host/share/file.png', true],
            ['FILE://\\\\host\\share', true],
            ['/assets/photo.jpg', false],
            ['assets//photo.jpg', false],
            ['C:\\site\\public\\photo.jpg', false],
            ['https://host/photo.jpg', false],
            ['file:///var/www/public/photo.jpg', false],
            ['', false],
        ];
    }

    #[Test]
    public function network_paths_never_reach_the_engine()
    {
        $host = self::HOST;
        $this->jpeg(public_path(self::PUBLIC_FOLDER.'/marker.jpg'), 9, 3);

        [$pdf, $warnings] = $this->renderWithWarnings(<<<HTML
            <html><head>
            <base href="//{$host}/share/">
            <link rel="stylesheet" href="//{$host}/share/style.css">
            <link rel="stylesheet" href=\\\\{$host}\\share\\unquoted.css>
            <style>
                @import url("//{$host}/share/import.css");
                @import '\\\\{$host}\\share\\string.css';
                @import/**/"//{$host}/share/comment.css";
                @font-face { font-family: "Remote"; src: url(file:////{$host}/share/font.ttf); }
                .box { background-image: url( '/\\{$host}/share/box.png' ); }
            </style>
            </head><body background="//{$host}/share/body.png">
            <p>Still made</p>
            <img src="//{$host}/share/photo.jpg">
            <img src=\\\\{$host}\\share\\unquoted.jpg>
            <img alt=">" src="//{$host}/share/after-a-quote.jpg">
            <img/src="//{$host}/share/after-a-slash.jpg">
            <table background="x) ; background-image: url(//{$host}/share/table.png"><tr><td>Cell</td></tr></table>
            <div class="box" style="background: url(\\\\{$host}\\share\\inline.png)">Inline</div>
            <a href="//{$host}/page">Away</a> <a href="\\\\{$host}\\page">Back</a> <a href="file:////{$host}/page">File</a>
            <img src="/pdf-generator-tests/marker.jpg">
            </body></html>
            HTML);

        $this->assertStringContainsString('Still made', $this->text($pdf));
        $this->assertStringContainsString('/URI (https://'.$host.'/page)', $pdf);
        $this->assertSame([], array_values(array_filter($warnings, fn ($w) => str_contains($w, $host))), 'A network path reached the engine.');
        // The page's own picture still loads: <base> is gone, so it is read from the public folder.
        $this->assertTrue($this->hasWidth($pdf, 9));
    }

    #[Test]
    public function a_stylesheet_that_names_a_network_path_is_not_loaded()
    {
        $this->jpeg(public_path(self::PUBLIC_FOLDER.'/marker.jpg'), 9, 3);
        $rule = '.m{background-image:url("/'.self::PUBLIC_FOLDER.'/marker.jpg");background-repeat:no-repeat;width:9px;height:3px}';

        File::put(public_path(self::PUBLIC_FOLDER.'/plain.css'), $rule);
        File::put(public_path(self::PUBLIC_FOLDER.'/network.css'), '@import url(//'.self::HOST.'/share/more.css);'.$rule);

        [$pdf] = $this->renderWithWarnings('<link rel="stylesheet" href="/'.self::PUBLIC_FOLDER.'/plain.css"><div class="m"></div>');
        $this->assertTrue($this->hasWidth($pdf, 9), 'A stylesheet in the public folder is used.');

        [$pdf, $warnings] = $this->renderWithWarnings('<link rel="stylesheet" href="/'.self::PUBLIC_FOLDER.'/network.css"><div class="m"></div>');
        $this->assertFalse($this->hasWidth($pdf, 9), 'The stylesheet with a network path was used.');
        $this->assertNotEmpty(array_filter($warnings, fn ($w) => str_contains($w, LocalFiles::NETWORK)));
        $this->assertSame([], array_values(array_filter($warnings, fn ($w) => str_contains($w, self::HOST))));

        // The same goes for a stylesheet or an SVG written into the page as a data: address.
        $css = base64_encode('@import url(//'.self::HOST.'/share/more.css);'.$rule);
        [$pdf, $warnings] = $this->renderWithWarnings('<link rel="stylesheet" href="data:text/css;base64,'.$css.'"><div class="m"></div>');
        $this->assertFalse($this->hasWidth($pdf, 9));
        $this->assertSame([], array_values(array_filter($warnings, fn ($w) => str_contains($w, self::HOST))));

        $svg = base64_encode('<svg '.self::XLINK.' width="9" height="3"><image xlink:href="/'.self::PUBLIC_FOLDER.'/marker.jpg" width="9" height="3"/></svg>');
        [$pdf] = $this->renderWithWarnings('<img src="data:image/svg+xml;base64,'.$svg.'" alt="Refused">');
        $this->assertStringContainsString('Refused', $this->text($pdf));
    }

    #[Test]
    public function the_parsed_page_loses_its_network_paths()
    {
        $doc = new DOMDocument;
        @$doc->loadHTML('<html><head><base href="//h/"><style>p { background: url(//h/a.png) } /* kept */ q { background: url(/b.png) }</style></head><body>'
            .'<a href="//h/page">A</a><a href="\\\\h\\page">B</a><a href="/local">C</a>'
            .'<img src="//h/x.png"><img src="/x.png"><p style="background: url(\'//h/y.png\'); color: red">P</p><p style="color: blue">Q</p>'
            .'</body></html>');

        LocalUrls::withoutNetworkPaths($doc);
        $html = $doc->saveHTML();

        $this->assertStringNotContainsString('<base', $html);
        $this->assertStringContainsString('<a href="https://h/page">A</a><a href="#">B</a><a href="/local">C</a>', $html);
        $this->assertStringContainsString('<img><img src="/x.png">', $html);
        $this->assertStringContainsString('style="background: url(\'\'); color: red"', $html);
        $this->assertStringContainsString('<p style="color: blue">Q</p>', $html);
        $this->assertStringContainsString('p { background: url() }  q { background: url(/b.png) }', $html);
    }

    private function logo(): string
    {
        $png = imagecreatetruecolor(3, 2);
        imagefill($png, 0, 0, imagecolorallocate($png, 250, 200, 0));
        ob_start();
        imagepng($png);
        $data = base64_encode((string) ob_get_clean());

        return '<svg '.self::XLINK.' width="120" height="40" viewBox="0 0 120 40">'
            .'<defs><linearGradient id="g"><stop offset="0" stop-color="#99ccff"/><stop offset="1" stop-color="#ffffff"/></linearGradient>'
            .'<circle id="dot" r="6" fill="#ffffff"/></defs>'
            .'<rect width="120" height="40" fill="#336699"/>'
            .'<rect x="4" y="4" width="30" height="32" fill="url(#g)"/>'
            .'<use xlink:href="#dot" x="60" y="20"/>'
            .'<image x="90" y="10" width="12" height="8" xlink:href="data:image/png;base64,'.$data.'"/>'
            .'</svg>';
    }

    private function putFile(string $path, string $content): void
    {
        File::ensureDirectoryExists(dirname($path));
        File::put($path, $content);
    }

    private function jpeg(string $path, int $width, int $height): string
    {
        File::ensureDirectoryExists(dirname($path));

        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 200, 10, 10));
        imagejpeg($image, $path);

        return $path;
    }

    /** Whether the PDF embeds a picture this many pixels wide. */
    private function hasWidth(string $pdf, int $width): bool
    {
        return (bool) preg_match('~/Width '.$width.'[\s/>]~', $pdf);
    }

    /** The PDF's drawing instructions, unpacked. */
    private function drawing(string $pdf): string
    {
        preg_match_all('~stream\r?\n(.*?)\r?\nendstream~s', $pdf, $streams);

        return implode("\n", array_map(fn ($stream) => @gzuncompress($stream) ?: $stream, $streams[1]));
    }

    /** @return array{0: string, 1: string[]} The PDF and the engine's warnings. */
    private function renderWithWarnings(string $html): array
    {
        $GLOBALS['_dompdf_warnings'] = [];
        $pdf = app(Renderer::class)->render($html);

        return [$pdf, array_map('strval', $GLOBALS['_dompdf_warnings'] ?? [])];
    }
}
