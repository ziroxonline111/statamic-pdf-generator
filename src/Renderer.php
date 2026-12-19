<?php

namespace KareliaLabs\PdfGenerator;

use Dompdf\Options;
use Illuminate\Support\Facades\File;

/**
 * Turns HTML into a PDF with dompdf, which needs no programs on the server.
 *
 * The engine never contacts another host: remote loading is off, and every
 * address other than data: and file: is refused before anything is opened.
 * Files are read only from public/ and from dompdf's own fonts, never from a
 * network path, and PHP and JavaScript in the HTML never run. See LocalFiles
 * for the files that are refused even there.
 */
class Renderer
{
    public function render(string $html, string $paper = 'a4', string $orientation = 'portrait', array $info = []): string
    {
        $dompdf = new Engine($this->options());
        $dompdf->setProtocol('file://');
        $dompdf->setBaseHost('');
        $dompdf->setBasePath(public_path().DIRECTORY_SEPARATOR);
        $dompdf->loadHtml(LocalUrls::rewrite($html), 'UTF-8');
        $dompdf->setPaper($paper, $orientation);
        $dompdf->render();

        foreach ($info as $key => $value) {
            if (is_string($value) && $value !== '') {
                $dompdf->addInfo($key, $value);
            }
        }

        return $dompdf->output();
    }

    public function options(): Options
    {
        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setAllowedProtocols(self::protocols($options));
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setChroot([public_path()]);
        $options->setDefaultFont('DejaVu Sans');
        $options->setDefaultMediaType('print');
        $options->setDpi(96);
        $options->setFontDir(self::fontCache());
        $options->setFontCache(self::fontCache());

        return $options;
    }

    /**
     * data: and file: (inside the chroot) are read, as LocalFiles allows. The
     * others are listed only to be refused: dompdf stops with an error on an
     * address whose protocol it was not told about, so a stylesheet with a web
     * font would break the PDF.
     */
    private static function protocols(Options $options): array
    {
        $refuse = ['rules' => [fn () => [false, 'Remote files are never loaded.']]];

        return LocalFiles::protocols($options) + [
            'http://' => $refuse,
            'https://' => $refuse,
            'ftp://' => $refuse,
            'ftps://' => $refuse,
            'phar://' => $refuse,
            'php://' => $refuse,
            'zip://' => $refuse,
            'glob://' => $refuse,
            'expect://' => $refuse,
            'compress.zlib://' => $refuse,
        ];
    }

    /**
     * dompdf keeps the measurements of fonts used through @font-face here.
     * Its own fonts stay in the vendor folder, which may be read-only.
     */
    public static function fontCache(): string
    {
        $directory = storage_path('framework/cache/pdf-generator/fonts');

        File::ensureDirectoryExists($directory);

        return $directory;
    }

    public static function version(): ?string
    {
        return class_exists(\Composer\InstalledVersions::class) && \Composer\InstalledVersions::isInstalled('dompdf/dompdf')
            ? ltrim((string) \Composer\InstalledVersions::getPrettyVersion('dompdf/dompdf'), 'v')
            : null;
    }
}
