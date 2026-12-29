<?php

declare(strict_types = 1);

namespace GrommasDietz\Areas\Tests\Integration;

use GrommasDietz\Areas\BlueprintAreas;
use GrommasDietz\Areas\Tests\TestCase;
use Kirby\Panel\Areas;

/**
 * Covers the menu icon and the menu entry of areas without an icon.
 *
 * The playground's page `home/welcome` uses the `note` blueprint
 * with the `text` icon.
 */
final class BlueprintAreasIconTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->bootKirby([
            'testBlueprints' => [
                'areas/plain.yml' => "title: Plain\n",
                'areas/welcome.yml' => <<<'YAML'
title: Welcome
query: site.find("home/welcome")
YAML,
                'areas/noted.yml' => <<<'YAML'
title: Noted
extends: pages/note
YAML,
                'areas/missing.yml' => <<<'YAML'
title: Lost
query: site.find("does-not-exist")
YAML,
            ],
        ])->impersonate('kirby');
    }

    public function testSiteBackedAreaWithoutIconUsesBox(): void
    {
        $this->assertSame('box', BlueprintAreas::icon('plain'));
        $this->assertSame('box', BlueprintAreas::view('plain')['icon']);
    }

    public function testSiteBackedAreaDoesNotTakeTheSiteIcon(): void
    {
        $this->bootKirby([
            'testBlueprints' => [
                'site.yml' => "title: Site\nicon: globe\n",
                'areas/plain.yml' => "title: Plain\n",
            ],
        ])->impersonate('kirby');

        $this->assertSame('box', BlueprintAreas::icon('plain'));
    }

    public function testPageBackedAreaWithoutIconUsesThePageIcon(): void
    {
        $this->assertSame('text', BlueprintAreas::icon('welcome'));
        $this->assertSame('text', BlueprintAreas::view('welcome')['icon']);
    }

    public function testAreaIconComesFromTheBlueprintItExtends(): void
    {
        $this->assertSame('text', BlueprintAreas::icon('noted'));
    }

    public function testOwnIconWinsOverThePageIcon(): void
    {
        $this->assertSame('home', BlueprintAreas::icon('home'));
    }

    public function testMenuUsesTheResolvedIcon(): void
    {
        $areas = Areas::for($this->kirby);

        $this->assertSame('text', $areas->get('welcome')?->icon());
        $this->assertSame('box', $areas->get('plain')?->icon());
    }

    public function testAreaWithUnresolvedQueryKeepsItsMenuEntry(): void
    {
        $this->assertSame('Lost', BlueprintAreas::title('missing'));
        $this->assertSame('box', BlueprintAreas::icon('missing'));
        $this->assertSame('Lost', Areas::for($this->kirby)->get('missing')?->label());
    }
}
