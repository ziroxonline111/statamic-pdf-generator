<?php

namespace KareliaLabs\PdfGenerator;

use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * A finished PDF and the name it is downloaded or attached under.
 */
final class Document
{
    public function __construct(
        public readonly string $content,
        public readonly string $filename,
    ) {
    }

    /**
     * A file name made only of ASCII letters, digits and dashes, so that every
     * browser, mail program and the Control Panel read it the same way.
     */
    public static function filename(?string $name, string $fallback = 'document'): string
    {
        $slug = Str::limit(Str::slug((string) $name), 100, '');

        return trim($slug, '-') !== '' ? trim($slug, '-').'.pdf' : Str::slug($fallback).'.pdf';
    }

    /** Saved as a file, for the Control Panel and for ?download=1 links. */
    public function download(): Response
    {
        return $this->response(HeaderUtils::DISPOSITION_ATTACHMENT);
    }

    /** Opened in the browser's own PDF viewer. */
    public function inline(): Response
    {
        return $this->response(HeaderUtils::DISPOSITION_INLINE);
    }

    private function response(string $disposition): Response
    {
        return new Response($this->content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition($disposition, $this->filename),
            'Content-Length' => (string) strlen($this->content),
            'X-Content-Type-Options' => 'nosniff',
            // Statamic's static cache must never keep a copy: the entry may be unpublished later.
            'X-Statamic-Uncacheable' => 'true',
        ]);
    }
}
