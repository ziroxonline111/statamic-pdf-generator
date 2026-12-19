<?php

namespace KareliaLabs\PdfGenerator\Tests;

use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Action;
use Statamic\Facades\Entry;

/**
 * The Download PDF action in entry listings and on the entry's own page.
 */
class EntryActionTest extends TestCase
{
    private function run_action($user, $entry, array $context = [])
    {
        return $this->actingAs($user)->postJson(
            $this->cp('collections/'.$entry->collectionHandle().'/entries/actions'),
            ['action' => 'download_pdf', 'selections' => [$entry->id()], 'values' => [], 'context' => $context]
        );
    }

    private function actionsFor($user, $item, array $context = []): array
    {
        $this->actingAs($user);

        return Action::for($item, $context)->map->handle()->all();
    }

    #[Test]
    public function the_action_downloads_the_entry_as_a_pdf()
    {
        $this->settings([['collection' => 'trips']]);

        $response = $this->run_action($this->super(), $this->trip());

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');

        // The Control Panel saves the file under the name in this header.
        $disposition = $response->headers->get('Content-Disposition');
        $this->assertMatchesRegularExpression('/^attachment.+filename\*?=(?:UTF-8\'\')?"?([^"]+)"?/i', $disposition);
        $this->assertStringContainsString('lakeland-by-canoe.pdf', $disposition);

        $this->assertStringContainsString('Five days by canoe in the Lakeland', $this->text($response->getContent()));
    }

    #[Test]
    public function the_action_is_offered_in_listings_and_on_the_entry_page_of_chosen_collections_only()
    {
        $super = $this->super();
        $trip = $this->trip();
        $page = tap(Entry::make()->collection('pages')->slug('about')->data(['title' => 'About us']))->save();

        $this->assertNotContains('download_pdf', $this->actionsFor($super, $trip));

        $this->settings([['collection' => 'trips']]);

        $this->assertContains('download_pdf', $this->actionsFor($super, $trip));
        $this->assertContains('download_pdf', $this->actionsFor($super, $trip, ['view' => 'form']));
        $this->assertNotContains('download_pdf', $this->actionsFor($super, $page));

        // One entry at a time: it is not offered for a selection of several.
        $other = $this->trip(slug: 'northern-lights');
        $this->assertNotContains('download_pdf', Action::forBulk(collect([$trip, $other]))->map->handle()->all());
    }

    #[Test]
    public function people_who_can_view_the_entry_can_download_it_and_others_cannot()
    {
        $this->settings([['collection' => 'trips']]);
        $trip = $this->trip();

        $this->role('editor', ['view trips entries']);
        $this->role('writer', ['view pages entries']);

        $editor = $this->user('editor@example.com', ['editor']);
        $writer = $this->user('writer@example.com', ['writer']);

        $this->assertContains('download_pdf', $this->actionsFor($editor, $trip));
        $this->run_action($editor, $trip)->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->assertNotContains('download_pdf', $this->actionsFor($writer, $trip));
        $this->run_action($writer, $trip)->assertForbidden();
    }

    #[Test]
    public function drafts_can_be_downloaded_in_the_control_panel()
    {
        $this->settings([['collection' => 'trips']]);

        $response = $this->run_action($this->super(), $this->trip(['title' => 'Draft trip'], published: false));

        $response->assertOk();
        $this->assertStringContainsString('Draft trip', $this->text($response->getContent()));
    }

    #[Test]
    public function entries_of_other_collections_are_refused_even_when_asked_for_directly()
    {
        $this->settings([['collection' => 'trips']]);
        $page = tap(Entry::make()->collection('pages')->slug('about')->data(['title' => 'About us']))->save();

        $this->run_action($this->super(), $page)
            ->assertOk()
            ->assertJson(['success' => false, 'message' => 'PDFs are not switched on for this collection.']);
    }

    #[Test]
    public function a_pdf_that_cannot_be_made_gives_a_message_instead_of_a_file()
    {
        $this->settings([['collection' => 'trips', 'template' => 'pdf/gone']]);

        $this->run_action($this->super(), $this->trip())
            ->assertOk()
            ->assertJson([
                'success' => false,
                'message' => 'The PDF could not be made: The PDF template pdf/gone was not found in resources/views.',
            ]);
    }

    #[Test]
    public function it_works_without_statamic_pro()
    {
        config(['statamic.editions.pro' => false]);
        $this->settings([['collection' => 'trips']]);

        $this->run_action($this->super(), $this->trip())->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }
}
