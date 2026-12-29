<?php

declare(strict_types = 1);

namespace GrommasDietz\Areas\Tests\Integration;

use GrommasDietz\Areas\BlueprintAreas;
use GrommasDietz\Areas\Panel\AreaPageFileViewController;
use GrommasDietz\Areas\Panel\AreaPageViewController;
use GrommasDietz\Areas\Tests\TestCase;
use Kirby\Cms\File;
use Kirby\Exception\PermissionException;
use Kirby\Panel\Areas;
use Kirby\Panel\Redirect;
use Kirby\Panel\Ui\Dialog;

/**
 * Covers where an area opens the pages its lists link to and its page and
 * file views inside the area.
 *
 * The playground's `home` area opens its subpages inside the area. Its
 * subpage `home/welcome` uses the `note` blueprint with the `text` icon.
 */
final class BlueprintAreasNavigationTest extends TestCase
{
    private const string NOSITE_EMAIL = 'nosite@kirby-blueprint-areas.test';

    /**
     * @var list<File>
     */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootKirby([
            'testBlueprints' => [
                'areas/welcome.yml' => <<<'YAML'
title: Welcome
query: site.find("home/welcome")
YAML,
                'areas/sitewide.yml' => <<<'YAML'
title: Sitewide
open: drawer

fields:
  sitepages:
    type: pagelist
YAML,
                'areas/unknown.yml' => <<<'YAML'
title: Unknown
query: site.find("home")
open: dialog
YAML,
                'users/nosite.yml' => <<<'YAML'
title: No site

permissions:
  access:
    site: false
YAML,
            ],
        ])->impersonate('kirby');
    }

    protected function tearDown(): void
    {
        if (isset($this->kirby)) {
            $this->kirby->impersonate('kirby');

            foreach ($this->files as $file) {
                $file->delete();
            }

            $this->kirby->user(self::NOSITE_EMAIL)?->delete();
        }

        parent::tearDown();
    }

    public function testOpenModes(): void
    {
        $areas = [];
        foreach (BlueprintAreas::list() as $area) {
            $areas[$area['id']] = $area;
        }

        $this->assertSame(
            ['link' => 'home', 'open' => 'area', 'scope' => 'home'],
            array_intersect_key($areas['home'], array_flip(['link', 'open', 'scope']))
        );
        $this->assertSame('view', $areas['fields']['open']);
        $this->assertNull($areas['fields']['scope']);
        $this->assertSame('view', $areas['unknown']['open']);
        $this->assertNull($areas['unknown']['scope']);

        // The site has no page scope: every page belongs to the site area.
        $this->assertSame('drawer', $areas['sitewide']['open']);
        $this->assertNull($areas['sitewide']['scope']);
    }

    public function testListLinkUsesTheAreaPrefix(): void
    {
        $this->bootKirby([
            'options' => [
                'grommasdietz.blueprint-areas' => [
                    'panel' => ['areaPrefix' => 'areas-'],
                ],
            ],
        ])->impersonate('kirby');

        $home = array_values(array_filter(
            BlueprintAreas::list(),
            static fn (array $area): bool => $area['id'] === 'home'
        ))[0];

        $this->assertSame('areas-home', $home['link']);
    }

    public function testOnlyOpeningAreasRegisterPageViews(): void
    {
        $patterns = fn (string $area): array => array_column(
            Areas::for($this->kirby)->get($area)?->views() ?? [],
            'pattern'
        );

        $this->assertSame(
            ['home', 'home/pages/(:any)', 'home/pages/(:any)/files/(:any)'],
            $patterns('home')
        );
        $this->assertSame(['fields'], $patterns('fields'));
        $this->assertSame(['unknown'], $patterns('unknown'));
    }

    public function testPageViewInsideTheArea(): void
    {
        $view = BlueprintAreas::pageView('home', 'home+welcome');

        $this->assertInstanceOf(AreaPageViewController::class, $view);
        $this->assertSame('home/welcome', $view->model()->id());

        // The area's own crumb leads the breadcrumb in the Panel.
        $this->assertSame(
            [['label' => 'Welcome', 'link' => '/home/pages/home+welcome']],
            $view->breadcrumb()
        );

        $props = $view->props();

        // Content, dialogs and drawers keep using the page's own API.
        $this->assertSame('/pages/home+welcome', $props['api']);
        $this->assertSame('/pages/home+welcome', $props['link']);
        $this->assertSame('/home/pages/home+welcome/?tab=main', $props['tab']['link']);
        $this->assertSame(
            ['/home/pages/home+welcome/?tab=main'],
            array_column($props['tabs'], 'link')
        );
    }

    public function testDeeperPageKeepsTheCrumbsBelowTheArea(): void
    {
        $child = $this->kirby->page('home/welcome')->createChild([
            'slug' => 'detail',
            'template' => 'note',
            'content' => ['title' => 'Detail'],
        ]);

        try {
            $view = BlueprintAreas::pageView('home', 'home+welcome+detail');

            $this->assertSame(
                [
                    ['label' => 'Welcome', 'link' => '/home/pages/home+welcome'],
                    ['label' => 'Detail', 'link' => '/home/pages/home+welcome+detail'],
                ],
                $view->breadcrumb()
            );
        } finally {
            $child->delete(true);
        }
    }

    public function testAreaPageItselfOpensItsOwnView(): void
    {
        $this->assertRedirectsTo('/pages/home', fn () => BlueprintAreas::pageView('home', 'home'));
    }

    public function testAreaWithoutPageScopeSendsPagesToTheirOwnView(): void
    {
        $this->assertRedirectsTo(
            '/pages/home+welcome',
            fn () => BlueprintAreas::pageView('sitewide', 'home+welcome')
        );
        $this->assertRedirectsTo(
            '/pages/home+welcome',
            fn () => BlueprintAreas::pageView('fields', 'home+welcome')
        );
    }

    public function testRedirectKeepsTheSelectedTab(): void
    {
        $this->bootKirby([
            'request' => ['query' => ['tab' => 'main']],
        ])->impersonate('kirby');

        $this->assertRedirectsTo(
            '/pages/home?tab=main',
            fn () => BlueprintAreas::pageView('home', 'home')
        );
    }

    public function testPageViewNeedsAccessToTheArea(): void
    {
        $editor = $this->kirby->users()->create([
            'email' => 'editor-' . uniqid() . '@kirby-blueprint-areas.test',
            'role' => 'editor',
            'password' => 'test-password',
        ]);

        try {
            $this->kirby->impersonate($editor->id());

            // The playground denies the `home` area to editors.
            $this->expectException(PermissionException::class);
            BlueprintAreas::pageView('home', 'home+welcome');
        } finally {
            $this->kirby->impersonate('kirby');
            $editor->delete();
        }
    }

    public function testPageViewNeedsAccessToTheSiteArea(): void
    {
        $user = $this->kirby->users()->create([
            'email' => self::NOSITE_EMAIL,
            'role' => 'nosite',
            'password' => 'test-password',
        ]);

        $this->kirby->impersonate($user->id());

        // The area itself stays open, its page views need the site area.
        $this->assertSame('home', BlueprintAreas::view('home')['id']);

        $this->expectException(PermissionException::class);
        BlueprintAreas::pageView('home', 'home+welcome');
    }

    public function testFileOfASubpageInsideTheArea(): void
    {
        $file = $this->createFile('home/welcome', 'sketch.svg');

        $view = BlueprintAreas::pageFileView('home', 'home+welcome', 'sketch.svg');

        $this->assertInstanceOf(AreaPageFileViewController::class, $view);
        $this->assertSame($file->id(), $view->model()->id());
        $this->assertSame(
            [
                ['label' => 'Welcome', 'link' => '/home/pages/home+welcome'],
                ['label' => 'sketch.svg', 'link' => '/home/pages/home+welcome/files/sketch.svg'],
            ],
            $view->breadcrumb()
        );
        $this->assertSame('/pages/home+welcome/files/sketch.svg', $view->props()['api']);
    }

    public function testFileOfTheAreaPageInsideTheArea(): void
    {
        $this->createFile('home', 'cover.svg');

        $view = BlueprintAreas::pageFileView('home', 'home', 'cover.svg');

        $this->assertSame(
            [['label' => 'cover.svg', 'link' => '/home/pages/home/files/cover.svg']],
            $view->breadcrumb()
        );
    }

    public function testFileOutsideTheScopeOpensItsOwnView(): void
    {
        $this->createFile('home', 'cover.svg');

        $this->assertRedirectsTo(
            '/pages/home/files/cover.svg',
            fn () => BlueprintAreas::pageFileView('welcome', 'home', 'cover.svg')
        );
    }

    public function testNativeListFieldDialogsWorkInsideTheArea(): void
    {
        $controller = BlueprintAreas::fieldDialog('home', 'notes', 'create');

        $this->assertInstanceOf(Dialog::class, $controller->load());
    }

    public function testNativeListFieldIgnoresTheOpenMode(): void
    {
        $view = BlueprintAreas::view('home');

        $this->assertSame('pagelist', $view['fieldProps']['notes']['type']);
        $this->assertArrayNotHasKey('open', $view['fieldProps']['notes']);
    }

    private function createFile(string $page, string $filename): File
    {
        $source = tempnam(sys_get_temp_dir(), 'blueprint-areas-');
        file_put_contents($source, '<svg xmlns="http://www.w3.org/2000/svg"/>');

        try {
            $file = $this->kirby->page($page)->createFile([
                'source' => $source,
                'filename' => $filename,
            ]);
        } finally {
            @unlink($source);
        }

        return $this->files[] = $file;
    }

    private function assertRedirectsTo(string $path, \Closure $callback): void
    {
        try {
            $callback();
            $this->fail('Expected a redirect to ' . $path);
        } catch (Redirect $redirect) {
            $this->assertSame($this->kirby->url('panel') . $path, $redirect->location());
        }
    }
}
