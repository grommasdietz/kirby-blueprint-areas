<?php

namespace GrommasDietz\Areas\Panel;

use Kirby\Cms\Page;
use Kirby\Panel\Controller\View\PageViewController;

/**
 * Kirby's page view for a subpage of an area's page, inside the area.
 *
 * The view keeps the page's API, so its content, dialogs, drawers and
 * dropdowns stay native. Only the breadcrumb, the tab links and the
 * sibling navigation point into the area.
 */
class AreaPageViewController extends PageViewController
{
    use AreaScopedView;

    public function __construct(
        Page $model,
        string $area,
        Page $scope
    ) {
        parent::__construct($model);

        $this->area  = $area;
        $this->scope = $scope;
    }

    public function breadcrumb(): array
    {
        return [
            ...$this->areaCrumbs(),
            [
                'label' => $this->model->title()->toString(),
                'link'  => $this->areaPath($this->panel->url(true)),
            ],
        ];
    }

    public function next(): array|null
    {
        return $this->areaLink(parent::next());
    }

    public function prev(): array|null
    {
        return $this->areaLink(parent::prev());
    }

    public function props(): array
    {
        return $this->areaProps(parent::props());
    }
}
