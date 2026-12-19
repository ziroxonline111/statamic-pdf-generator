<?php

namespace KareliaLabs\PdfGenerator\Tests;

use KareliaLabs\PdfGenerator\PublicLink;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Antlers;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;

/**
 * The PDF link on the site: only for entries the public can already see.
 */
class PublicLinkTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->settings([['collection' => 'trips', 'public' => true]]);
    }

    private function link($entry): string
    {
        return '/!/pdf-generator/entries/'.$entry->id();
    }

    private function tag(string $template, $entry): string
    {
        // Trusted, as in a template file. Field content may only use the tags Statamic allows there.
        return trim((string) Antlers::parse($template, $entry->toAugmentedArray(), true));
    }

    #[Test]
    public function a_published_entry_opens_as_a_pdf_in_the_browser()
    {
        $response = $this->get($this->link($this->trip()));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
        $response->assertHeader('Content-Disposition', 'inline; filename=lakeland-by-canoe.pdf');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        // Never stored by Statamic's static cache.
        $response->assertHeader('X-Statamic-Uncacheable', 'true');

        $this->assertStringContainsString('Five days by canoe in the Lakeland', $this->text($response->getContent()));
    }

    #[Test]
    public function the_download_link_saves_the_file()
    {
        $this->get($this->link($this->trip()).'?download=1')
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename=lakeland-by-canoe.pdf');
    }

    #[Test]
    public function drafts_are_never_rendered_for_visitors()
    {
        $this->get($this->link($this->trip(published: false)))->assertNotFound();
    }

    #[Test]
    public function scheduled_entries_are_never_rendered_for_visitors()
    {
        $this->get($this->link($this->trip(date: now()->addMonth()->format('Y-m-d'))))->assertNotFound();
    }

    #[Test]
    public function expired_entries_are_never_rendered_for_visitors()
    {
        Collection::find('trips')->pastDateBehavior('private')->futureDateBehavior('public')->save();

        $this->get($this->link($this->trip(date: '2026-01-10')))->assertNotFound();
    }

    #[Test]
    public function password_protected_entries_are_never_rendered_for_visitors()
    {
        $this->get($this->link($this->trip(['protect' => 'password'])))->assertNotFound();
    }

    #[Test]
    public function nothing_is_rendered_while_the_whole_site_is_protected()
    {
        $trip = $this->trip();
        config(['statamic.protect.default' => 'password']);

        $this->get($this->link($trip))->assertNotFound();
    }

    #[Test]
    public function entries_without_a_page_of_their_own_have_no_public_pdf()
    {
        Collection::make('notes')->title('Notes')->save();
        $this->settings([['collection' => 'notes', 'public' => true]]);

        $note = tap(Entry::make()->collection('notes')->slug('a-note')->data(['title' => 'A note']))->save();

        $this->get($this->link($note))->assertNotFound();
    }

    #[Test]
    public function entries_that_redirect_have_no_public_pdf()
    {
        $away = $this->trip(['redirect' => 'https://example.com/elsewhere', 'summary' => 'Only on the redirected entry']);
        $gone = $this->trip(['redirect' => 404, 'summary' => 'Behind a 404 redirect'], slug: 'gone');

        // Their pages send visitors elsewhere or show the 404 page, and so do their PDF links.
        $this->get('/trips/lakeland-by-canoe')->assertRedirect('https://example.com/elsewhere');
        $this->get('/trips/gone')->assertNotFound();

        foreach ([$away, $gone] as $entry) {
            $this->get($this->link($entry))->assertNotFound();
            $this->assertSame('', $this->tag('{{ pdf_generator }}', $entry));
            $this->assertSame('', $this->tag('{{ pdf_generator:url }}', $entry));
            $this->assertSame('', $this->tag('{{ pdf_generator }}<a href="{{ url }}">PDF</a>{{ /pdf_generator }}', $entry));
        }

        // Without the redirect, the same entry has its PDF again.
        tap(Entry::find($gone->id()))->remove('redirect')->save();
        $this->get($this->link($gone))->assertOk();
    }

    #[Test]
    public function collections_without_the_public_link_switched_on_have_no_public_pdf()
    {
        $trip = $this->trip();

        $this->settings([['collection' => 'trips', 'public' => false]]);
        $this->get($this->link($trip))->assertNotFound();

        $this->settings([]);
        $this->get($this->link($trip))->assertNotFound();
    }

    #[Test]
    public function unknown_entries_are_not_found()
    {
        $this->get('/!/pdf-generator/entries/no-such-entry')->assertNotFound();
    }

    #[Test]
    public function visitors_are_limited_to_thirty_pdfs_a_minute()
    {
        for ($i = 0; $i < 30; $i++) {
            $this->get('/!/pdf-generator/entries/missing-'.$i)->assertNotFound();
        }

        $this->get('/!/pdf-generator/entries/missing-31')->assertStatus(429);
    }

    #[Test]
    public function the_tag_gives_the_link_of_the_current_entry()
    {
        $trip = $this->trip();
        $url = PublicLink::url($trip);

        $this->assertSame('http://localhost/!/pdf-generator/entries/'.$trip->id(), $url);
        $this->assertSame($url, $this->tag('{{ pdf_generator }}', $trip));
        $this->assertSame($url, $this->tag('{{ pdf_generator:url }}', $trip));
        $this->assertSame($url.'?download=1', $this->tag('{{ pdf_generator download="true" }}', $trip));

        $this->assertSame(
            '<a href="'.$url.'">PDF</a> <a href="'.$url.'?download=1">lakeland-by-canoe.pdf</a>',
            $this->tag('{{ pdf_generator }}<a href="{{ url }}">PDF</a> <a href="{{ download_url }}">{{ filename }}</a>{{ /pdf_generator }}', $trip)
        );

        // Another entry by its id.
        $other = $this->trip(['title' => 'Northern lights'], slug: 'northern-lights');
        $this->assertSame(PublicLink::url($other), $this->tag('{{ pdf_generator:url entry="'.$other->id().'" }}', $trip));
    }

    #[Test]
    public function the_tag_gives_nothing_for_entries_visitors_cannot_open()
    {
        $draft = $this->trip(published: false);

        $this->assertSame('', $this->tag('{{ pdf_generator }}', $draft));
        $this->assertSame('', $this->tag('{{ pdf_generator:url }}', $draft));
        $this->assertSame('', $this->tag('{{ pdf_generator }}<a href="{{ url }}">PDF</a>{{ /pdf_generator }}', $draft));
    }
}
