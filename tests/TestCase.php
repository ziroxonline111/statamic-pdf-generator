<?php

namespace KareliaLabs\PdfGenerator\Tests;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use KareliaLabs\PdfGenerator\ServiceProvider;
use KareliaLabs\PdfGenerator\Settings;
use Smalot\PdfParser\Parser;
use Statamic\Facades\Addon;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Role;
use Statamic\Facades\User;
use Statamic\Testing\AddonTestCase;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;

abstract class TestCase extends AddonTestCase
{
    use PreventsSavingStacheItemsToDisk;

    protected string $addonServiceProvider = ServiceProvider::class;

    /** Where the test images live, inside the public folder like a site's assets. */
    protected const PUBLIC_FOLDER = 'pdf-generator-tests';

    protected function setUp(): void
    {
        parent::setUp();

        File::deleteDirectory($this->fixtures('blueprints'));
        File::deleteDirectory($this->fixtures('forms'));
        File::deleteDirectory(public_path(self::PUBLIC_FOLDER));
        $this->deleteSettingsFile();
        Settings::flush();

        View::addLocation(__DIR__.'/views');

        $this->image('photos/harbour.jpg', [40, 90, 140]);
        $this->image('photos/lighthouse.jpg', [200, 150, 90]);

        AssetContainer::make('assets')->disk('test_assets')->title('Assets')->save();

        Blueprint::make('trip')->setNamespace('collections.trips')->setContents(['tabs' => ['main' => ['sections' => [['fields' => [
            ['handle' => 'title', 'field' => ['type' => 'text', 'display' => 'Title']],
            ['handle' => 'image', 'field' => ['type' => 'assets', 'display' => 'Image', 'container' => 'assets', 'max_files' => 1]],
            ['handle' => 'summary', 'field' => ['type' => 'textarea', 'display' => 'Summary']],
            ['handle' => 'content', 'field' => ['type' => 'bard', 'display' => 'Itinerary', 'container' => 'assets', 'buttons' => ['h2', 'bold', 'link', 'image']]],
            ['handle' => 'price', 'field' => ['type' => 'integer', 'display' => 'Price']],
            ['handle' => 'difficulty', 'field' => ['type' => 'select', 'display' => 'Difficulty', 'options' => ['easy' => 'Easy', 'moderate' => 'Moderate']]],
            ['handle' => 'included', 'field' => ['type' => 'checkboxes', 'display' => 'Included', 'options' => ['guide' => 'English-speaking guide', 'sauna' => 'Evening sauna']]],
            ['handle' => 'days', 'field' => ['type' => 'grid', 'display' => 'Days', 'fields' => [
                ['handle' => 'day', 'field' => ['type' => 'text', 'display' => 'Day']],
                ['handle' => 'plan', 'field' => ['type' => 'text', 'display' => 'Plan']],
            ]]],
        ]]]]]])->save();

        Collection::make('trips')->title('Trips')->routes('/trips/{slug}')->dated(true)
            ->futureDateBehavior('private')->pastDateBehavior('public')->save();

        Collection::make('pages')->title('Pages')->routes('/{slug}')->save();
    }

    protected function tearDown(): void
    {
        $this->deleteSettingsFile();
        File::deleteDirectory($this->fixtures('blueprints'));
        File::deleteDirectory($this->fixtures('forms'));
        File::deleteDirectory(public_path(self::PUBLIC_FOLDER));

        parent::tearDown();
    }

    protected function resolveApplicationConfiguration($app)
    {
        parent::resolveApplicationConfiguration($app);

        $app['config']->set('statamic.editions.pro', true);
        $app['config']->set('statamic.system.blueprints_path', $this->fixtures('blueprints'));
        $app['config']->set('statamic.forms.forms', $this->fixtures('forms'));
        $app['config']->set('filesystems.disks.test_assets', [
            'driver' => 'local',
            'root' => public_path(self::PUBLIC_FOLDER),
            'url' => '/'.self::PUBLIC_FOLDER,
        ]);
    }

    protected function fixtures(string $path = ''): string
    {
        return __DIR__.'/__fixtures__'.($path ? '/'.$path : '');
    }

    /** Saves the settings the way the Control Panel settings page does. */
    protected function settings(array $collections = [], array $forms = []): void
    {
        $defaults = ['template' => null, 'paper' => 'a4', 'orientation' => 'portrait'];

        Addon::get(Settings::PACKAGE)->settings()
            ->set('collections', array_map(fn ($row) => $row + $defaults + ['public' => false], $collections))
            ->set('forms', array_map(fn ($row) => $row + $defaults, $forms))
            ->save();

        Settings::flush();
    }

    protected function trip(array $data = [], bool $published = true, string $date = '2026-11-20', string $slug = 'lakeland-by-canoe')
    {
        $entry = Entry::make()
            ->collection('trips')
            ->blueprint('trip')
            ->slug($slug)
            ->date($date)
            ->published($published)
            ->data(array_merge([
                'title' => 'Five days by canoe in the Lakeland',
                'image' => 'photos/harbour.jpg',
                'summary' => 'Paddle from island to island across clear lakes.',
                'content' => [
                    ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'The Lakeland has more water than land.']]],
                    ['type' => 'heading', 'attrs' => ['level' => 2], 'content' => [['type' => 'text', 'text' => 'Day 1: Arrival at the harbour']]],
                    ['type' => 'image', 'attrs' => ['src' => 'asset::assets::photos/lighthouse.jpg', 'alt' => 'The lighthouse']],
                    ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Dinner is served on the jetty.']]],
                ],
                'price' => 890,
                'difficulty' => 'moderate',
                'included' => ['guide', 'sauna'],
            ], $data));

        $entry->save();

        return $entry;
    }

    /** The text of a PDF, with its line breaks turned into spaces. */
    protected function text(string $pdf): string
    {
        return preg_replace('/\s+/u', ' ', (new Parser)->parseContent($pdf)->getText());
    }

    protected function images(string $pdf): int
    {
        return count((new Parser)->parseContent($pdf)->getObjectsByType('XObject', 'Image'));
    }

    protected function image(string $path, array $rgb, string $type = 'jpg'): string
    {
        $file = public_path(self::PUBLIC_FOLDER.'/'.$path);
        File::ensureDirectoryExists(dirname($file));

        $image = imagecreatetruecolor(240, 160);
        imagefill($image, 0, 0, imagecolorallocate($image, ...$rgb));
        $type === 'png' ? imagepng($image, $file) : imagejpeg($image, $file, 90);

        return $file;
    }

    protected function role(string $handle, array $permissions): void
    {
        Role::make($handle)->title(ucfirst($handle))->permissions(array_merge(['access cp'], $permissions))->save();
    }

    protected function user(string $email, array $roles = [])
    {
        $user = User::make()->email($email);

        foreach ($roles as $role) {
            $user->assignRole($role);
        }

        $user->save();

        return $user;
    }

    protected function super()
    {
        $user = User::make()->email('super@example.com')->makeSuper();
        $user->save();

        return $user;
    }

    protected function cp(string $path): string
    {
        return '/'.trim(config('statamic.cp.route', 'cp'), '/').'/'.ltrim($path, '/');
    }

    private function deleteSettingsFile(): void
    {
        $addon = Addon::get(Settings::PACKAGE);

        if ($addon && File::exists($path = resource_path("addons/{$addon->slug()}.yaml"))) {
            File::delete($path);
        }
    }
}
