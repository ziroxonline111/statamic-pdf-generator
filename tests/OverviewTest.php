<?php

namespace KareliaLabs\PdfGenerator\Tests;

use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Form;

/**
 * Tools > PDF Generator: what is set up, and a preview of each PDF.
 */
class OverviewTest extends TestCase
{
    private function booking()
    {
        Blueprint::make('booking')->setNamespace('forms')->setContents(['tabs' => ['main' => ['sections' => [['fields' => [
            ['handle' => 'name', 'field' => ['type' => 'text', 'display' => 'Your name']],
        ]]]]]])->save();

        Form::make('booking')->title('Booking request')->store(true)->email([
            ['to' => 'bookings@example.com', 'subject' => 'New booking request'],
        ])->save();

        // Statamic moves the fields into the form file on save; a fresh copy has them.
        $submission = Form::find('booking')->makeSubmission()->data(['name' => 'Test Traveller']);
        $submission->save();

        return $submission;
    }

    #[Test]
    public function guests_are_sent_to_the_login()
    {
        $this->get($this->cp('pdf-generator'))->assertRedirect();
    }

    #[Test]
    public function people_who_cannot_change_the_settings_cannot_open_it()
    {
        $this->role('editor', ['view trips entries']);

        $this->actingAs($this->user('editor@example.com', ['editor']))
            ->get($this->cp('pdf-generator'))
            ->assertRedirect();

        $this->actingAs($this->user('other@example.com', ['editor']))
            ->getJson($this->cp('pdf-generator'))
            ->assertForbidden();
    }

    #[Test]
    public function it_lists_what_is_set_up_with_a_preview_of_the_latest_pdf()
    {
        $trip = $this->trip();
        $submission = $this->booking();

        $this->settings(
            [['collection' => 'trips', 'template' => 'pdf/trip', 'public' => true], ['collection' => 'gone']],
            [['form' => 'booking']],
        );

        $this->actingAs($this->super())
            ->get($this->cp('pdf-generator'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('statamic-pdf-generator::Overview')
                ->where('collections.0.handle', 'trips')
                ->where('collections.0.title', 'Trips')
                ->where('collections.0.routed', true)
                ->where('collections.0.template', 'pdf/trip')
                ->where('collections.0.templateFound', true)
                ->where('collections.0.public', true)
                ->where('collections.0.preview.title', 'Five days by canoe in the Lakeland')
                ->where('collections.0.preview.url', cp_route('pdf-generator.preview.entry', $trip->id()))
                ->where('collections.1.exists', false)
                ->where('forms.0.title', 'Booking request')
                ->where('forms.0.emails', 1)
                ->where('forms.0.templateFound', true)
                ->where('forms.0.preview.url', cp_route('pdf-generator.preview.submission', ['booking', $submission->id()]))
                ->where('engine.gd', extension_loaded('gd'))
                ->has('engine.dompdf')
                ->etc()
            );
    }

    #[Test]
    public function the_preview_opens_the_pdf_of_an_entry_or_a_submission()
    {
        $trip = $this->trip(['title' => 'Draft trip'], published: false);
        $submission = $this->booking();
        $this->settings([['collection' => 'trips']], [['form' => 'booking']]);

        $super = $this->super();

        $response = $this->actingAs($super)->get(cp_route('pdf-generator.preview.entry', $trip->id()));
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('inline;', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('Draft trip', $this->text($response->getContent()));

        $response = $this->actingAs($super)->get(cp_route('pdf-generator.preview.submission', ['booking', $submission->id()]));
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('Your name Test Traveller', $this->text($response->getContent()));
    }

    #[Test]
    public function previews_follow_the_permissions_of_the_entry_and_the_form()
    {
        $trip = $this->trip();
        $submission = $this->booking();
        $this->settings([['collection' => 'trips']], [['form' => 'booking']]);

        $this->role('editor', ['view trips entries']);
        $this->role('writer', ['view pages entries']);
        $editor = $this->user('editor@example.com', ['editor']);
        $writer = $this->user('writer@example.com', ['writer']);

        $this->actingAs($editor)->get(cp_route('pdf-generator.preview.entry', $trip->id()))->assertOk();
        $this->actingAs($writer)->getJson(cp_route('pdf-generator.preview.entry', $trip->id()))->assertForbidden();
        $this->actingAs($editor)->getJson(cp_route('pdf-generator.preview.submission', ['booking', $submission->id()]))->assertForbidden();

        // Opened as a page, the Control Panel sends them back with a message.
        $this->actingAs($writer)->get(cp_route('pdf-generator.preview.entry', $trip->id()))->assertRedirect();
    }

    #[Test]
    public function previews_are_only_made_for_collections_and_forms_that_are_set_up()
    {
        $trip = $this->trip();
        $submission = $this->booking();

        $this->actingAs($this->super())->get(cp_route('pdf-generator.preview.entry', $trip->id()))->assertNotFound();
        $this->actingAs($this->super())->get(cp_route('pdf-generator.preview.submission', ['booking', $submission->id()]))->assertNotFound();
    }

    #[Test]
    public function a_preview_that_cannot_be_made_says_why()
    {
        $trip = $this->trip();
        $this->settings([['collection' => 'trips', 'template' => 'pdf/gone']]);

        $this->actingAs($this->super())
            ->get(cp_route('pdf-generator.preview.entry', $trip->id()))
            ->assertStatus(500)
            ->assertSee('The PDF could not be made: The PDF template pdf/gone was not found in resources/views.', false);
    }
}
