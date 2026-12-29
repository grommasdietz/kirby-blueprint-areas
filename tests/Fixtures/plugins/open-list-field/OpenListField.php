<?php

declare(strict_types = 1);

namespace Tests\BlueprintAreas;

use Kirby\Cms\Find;
use Kirby\Exception\NotFoundException;
use Kirby\Form\Field\PageListField;
use Kirby\Panel\Ui\Drawer;

/**
 * A `pagelist` field that opens its pages in a drawer with `open: drawer`,
 * like a list field from another plugin would
 */
final class OpenListField extends PageListField
{
    use OpensModels;

    public function drawers(): array
    {
        if ($this->open !== 'drawer') {
            return parent::drawers();
        }

        return [
            ...parent::drawers(),
            [
                'pattern' => 'pages/(:any)',
                'action'  => function (string $id): Drawer {
                    $page = Find::page($id) ?? throw new NotFoundException('Page not found');

                    return new Drawer(
                        component: 'k-text-drawer',
                        class: 'k-open-drawer',
                        icon: 'page',
                        title: $page->title()->value(),
                        text: $page->content()->get('text')->escape()->value()
                    );
                },
            ],
        ];
    }
}
