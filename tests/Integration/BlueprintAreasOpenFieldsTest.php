<?php

declare(strict_types = 1);

namespace GrommasDietz\Areas\Tests\Integration;

use GrommasDietz\Areas\BlueprintAreas;
use GrommasDietz\Areas\Tests\TestCase;
use Kirby\Cms\App;
use Kirby\Exception\PermissionException;
use Kirby\Panel\Ui\Drawer;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The area's `open` mode as the default `open` prop of its fields that link
 * to models, with list, picker and buttons fields that declare the prop and
 * a `pagelist` field that opens drawers, as another plugin could add them.
 *
 * The fixture replaces Kirby's field classes, which Kirby keeps in a static
 * registry, so each test runs in its own process.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class BlueprintAreasOpenFieldsTest extends TestCase
{
    private const string READONLY_EMAIL = 'drawers-readonly@kirby-blueprint-areas.test';

    protected function setUp(): void
    {
        parent::setUp();

        $this->boot()->impersonate('kirby');
    }

    protected function tearDown(): void
    {
        if (isset($this->kirby)) {
            $this->kirby->impersonate('kirby');
            $this->kirby->user(self::READONLY_EMAIL)?->delete();
        }

        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function boot(array $overrides = []): App
    {
        return $this->bootKirby([
            'testPluginsAfter' => ['open-list-field'],
            'testBlueprints' => [
                'areas/drawers.yml' => <<<'YAML'
title: Drawers
query: site.find("home")
open: drawer

fields:
  notes:
    type: pagelist
  pinned:
    type: pagelist
    open: view
  caption:
    type: text
  folders:
    type: pagepicker
  related:
    type: pages
  links:
    type: buttons
    buttons:
      - text: Welcome
        link: pages/home+welcome
  details:
    type: disclosure
    text: More
YAML,
                'users/drawersreadonly.yml' => <<<'YAML'
title: Drawers read-only

permissions:
  pages:
    update: false
YAML,
            ],
            ...$overrides,
        ]);
    }

    public function testListFieldsFollowTheAreaUnlessTheySetOpen(): void
    {
        $props = BlueprintAreas::view('drawers')['fieldProps'];

        $this->assertSame('drawer', $props['notes']['open']);
        $this->assertSame('view', $props['pinned']['open']);
    }

    public function testPickerAndButtonsFieldsFollowTheArea(): void
    {
        $props = BlueprintAreas::view('drawers')['fieldProps'];

        $this->assertSame('drawer', $props['folders']['open']);
        // `pages` is Kirby's alias of `pagepicker`
        $this->assertSame('drawer', $props['related']['open']);
        $this->assertSame('drawer', $props['links']['open']);
    }

    public function testOtherFieldsDoNotReceiveTheOpenMode(): void
    {
        $props = BlueprintAreas::view('drawers')['fieldProps'];

        $this->assertArrayNotHasKey('open', $props['caption']);
        // a prop of the same name with its own meaning keeps its value
        $this->assertFalse($props['details']['open']);
    }

    public function testAreaWithoutOpenLeavesListFieldsAlone(): void
    {
        $this->bootKirby([
            'testPluginsAfter' => ['open-list-field'],
            'testBlueprints' => [
                'areas/drawers.yml' => <<<'YAML'
title: Drawers
query: site.find("home")

fields:
  notes:
    type: pagelist
YAML,
            ],
        ])->impersonate('kirby');

        $this->assertSame('view', BlueprintAreas::view('drawers')['fieldProps']['notes']['open']);
    }

    public function testListFieldOpensItsDrawerThroughTheArea(): void
    {
        $drawer = BlueprintAreas::fieldDrawer('drawers', 'notes', 'pages/home+welcome')->load();

        $this->assertInstanceOf(Drawer::class, $drawer);
        $this->assertSame('Welcome', $drawer->title);
    }

    public function testListFieldWithOpenViewHasNoDrawer(): void
    {
        $this->expectExceptionMessage('No route found for path: "pages/home+welcome"');
        BlueprintAreas::fieldDrawer('drawers', 'pinned', 'pages/home+welcome')->load();
    }

    public function testReadOnlyUserMayOpenButNotSubmitFieldDrawers(): void
    {
        $user = $this->kirby->users()->create([
            'email' => self::READONLY_EMAIL,
            'role' => 'drawersreadonly',
            'password' => 'test-password',
        ]);
        $this->kirby->impersonate($user->id());

        $this->assertInstanceOf(
            Drawer::class,
            BlueprintAreas::fieldDrawer('drawers', 'notes', 'pages/home+welcome')->load()
        );

        // Submitting a drawer is a change and needs update access.
        $this->boot(['request' => ['method' => 'POST']])->impersonate(self::READONLY_EMAIL);

        $this->expectException(PermissionException::class);
        BlueprintAreas::fieldDrawer('drawers', 'notes', 'pages/home+welcome');
    }
}
