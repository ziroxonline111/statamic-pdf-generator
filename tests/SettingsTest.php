<?php

namespace KareliaLabs\PdfGenerator\Tests;

use KareliaLabs\PdfGenerator\Settings;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Addon;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Form;

/**
 * The addon's settings page: which collections and forms get PDFs.
 */
class SettingsTest extends TestCase
{
    private function save($user, array $collections = [], array $forms = [])
    {
        return $this->actingAs($user)->patchJson(
            cp_route('addons.settings.update', Addon::get(Settings::PACKAGE)->slug()),
            ['collections' => $collections, 'forms' => $forms]
        );
    }

    private function row(array $values): array
    {
        return array_merge(['id' => uniqid(), 'template' => null, 'paper' => 'a4', 'orientation' => 'portrait'], $values);
    }

    #[Test]
    public function the_settings_page_opens()
    {
        $this->actingAs($this->super())
            ->get(cp_route('addons.settings.edit', Addon::get(Settings::PACKAGE)->slug()))
            ->assertOk();
    }

    #[Test]
    public function collections_and_forms_are_saved()
    {
        Blueprint::make('booking')->setNamespace('forms')->setContents(['fields' => [['handle' => 'name', 'field' => ['type' => 'text']]]])->save();
        Form::make('booking')->title('Booking request')->save();

        $this->save($this->super(), [
            $this->row(['collection' => ['trips'], 'template' => 'pdf/trip', 'paper' => 'letter', 'orientation' => 'landscape', 'public' => true]),
        ], [
            $this->row(['form' => ['booking'], 'template' => 'pdf/booking']),
        ])->assertSuccessful();

        Settings::flush();

        $this->assertSame(
            ['handle' => 'trips', 'template' => 'pdf/trip', 'paper' => 'letter', 'orientation' => 'landscape', 'public' => true],
            Settings::collection('trips')
        );
        $this->assertSame('pdf/booking', Settings::form('booking')['template']);
        $this->assertNull(Settings::collection('pages'));
    }

    #[Test]
    public function a_collection_can_be_listed_only_once()
    {
        $this->save($this->super(), [
            $this->row(['collection' => ['trips']]),
            $this->row(['collection' => ['trips'], 'paper' => 'letter']),
        ])->assertUnprocessable()->assertJsonFragment(['The collection in row 2 is already listed in row 1.']);
    }

    #[Test]
    public function a_template_that_does_not_exist_is_refused()
    {
        $this->save($this->super(), [
            $this->row(['collection' => ['trips'], 'template' => 'pdf/gone']),
        ])->assertUnprocessable()->assertJsonFragment(['Row 1: the template pdf/gone was not found in resources/views.']);
    }

    #[Test]
    public function templates_outside_the_site_views_are_refused()
    {
        foreach (['../../.env', 'statamic-pdf-generator::entry'] as $template) {
            $this->save($this->super(), [
                $this->row(['collection' => ['trips'], 'template' => $template]),
            ])->assertUnprocessable();
        }
    }

    #[Test]
    public function only_people_who_may_change_addon_settings_can_save()
    {
        $this->role('editor', ['view trips entries']);

        $this->save($this->user('editor@example.com', ['editor']), [
            $this->row(['collection' => ['trips']]),
        ])->assertForbidden();

        $this->assertNull(Settings::collection('trips'));
    }

    #[Test]
    public function settings_saved_by_hand_with_odd_values_fall_back_to_safe_ones()
    {
        Addon::get(Settings::PACKAGE)->settings()->set('collections', [
            ['collection' => 'trips', 'template' => '  ', 'paper' => 'tabloid', 'orientation' => 'sideways', 'public' => 'yes'],
            ['collection' => 'trips', 'paper' => 'letter'],
            ['template' => 'pdf/trip'],
        ])->save();
        Settings::flush();

        $this->assertSame(
            ['handle' => 'trips', 'template' => null, 'paper' => 'a4', 'orientation' => 'portrait', 'public' => false],
            Settings::collection('trips')
        );
        $this->assertCount(1, Settings::collections());
    }
}
