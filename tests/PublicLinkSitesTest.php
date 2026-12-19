<?php

namespace KareliaLabs\PdfGenerator\Tests;

use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Antlers;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Site;

/**
 * On a multisite install, the PDF link serves the entries of the site the
 * visitor is on, never those of a site on another domain.
 */
class PublicLinkSitesTest extends TestCase
{
    protected function resolveApplicationConfiguration($app)
    {
        parent::resolveApplicationConfiguration($app);

        $app['config']->set('statamic.system.multisite', true);
    }

    protected function setUp(): void
    {
        parent::setUp();

        Site::setSites([
            'default' => ['name' => 'Public', 'url' => 'http://localhost/', 'locale' => 'en_US'],
            'fr' => ['name' => 'French', 'url' => 'http://localhost/fr/', 'locale' => 'fr_FR'],
            'intranet' => ['name' => 'Intranet', 'url' => 'http://intranet.internal/', 'locale' => 'en_US'],
        ]);

        Collection::find('trips')->sites(['default', 'fr', 'intranet'])->save();
        $this->settings([['collection' => 'trips', 'public' => true]]);
    }

    private function intranetEntry()
    {
        $entry = Entry::make()->collection('trips')->blueprint('trip')->locale('intranet')
            ->slug('salary-bands')->date('2026-11-20')->published(true)
            ->data(['title' => 'Staff salary bands', 'summary' => 'Intranet only text']);

        $entry->save();

        return Entry::find($entry->id());
    }

    private function tag(string $template, string $site): string
    {
        Site::setCurrent($site);

        try {
            return trim((string) Antlers::parse($template, [], true));
        } finally {
            Site::setCurrent(null);
        }
    }

    #[Test]
    public function an_entry_of_a_site_on_another_domain_is_only_served_there()
    {
        $entry = $this->intranetEntry();

        $this->get('http://localhost/!/pdf-generator/entries/'.$entry->id())->assertNotFound();

        $pdf = $this->get('http://intranet.internal/!/pdf-generator/entries/'.$entry->id())->assertOk()->getContent();
        $this->assertStringContainsString('Intranet only text', $this->text($pdf));
    }

    #[Test]
    public function sites_at_the_same_address_share_the_link()
    {
        $origin = $this->trip();
        $fr = tap($origin->makeLocalization('fr')->data(['title' => 'Cinq jours en canoë']))->save();

        $this->get('http://localhost/!/pdf-generator/entries/'.$origin->id())->assertOk();
        $pdf = $this->get('http://localhost/!/pdf-generator/entries/'.$fr->id())->assertOk()->getContent();
        $this->assertStringContainsString('Cinq jours en cano', $this->text($pdf));

        // But not on the other domain.
        $this->get('http://intranet.internal/!/pdf-generator/entries/'.$origin->id())->assertNotFound();
    }

    #[Test]
    public function the_tag_gives_no_link_to_an_entry_of_another_domain()
    {
        $entry = $this->intranetEntry();
        $template = '{{ pdf_generator:url entry="'.$entry->id().'" }}';

        $this->assertSame('', $this->tag($template, 'default'));
        $this->assertSame('', $this->tag($template, 'fr'));
        $this->assertStringEndsWith('/!/pdf-generator/entries/'.$entry->id(), $this->tag($template, 'intranet'));
    }
}
