<?php

namespace GrommasDietz\Areas\Panel;

use Kirby\Cms\File;
use Kirby\Cms\Page;
use Kirby\Panel\Controller\View\PageFileViewController;

/**
 * Kirby's file view for a file of an area's page or one of its subpages,
 * inside the area.
 */
class AreaPageFileViewController extends PageFileViewController
{
    use AreaScopedView;

    public function __construct(
        File $model,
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
                'label' => $this->model->filename(),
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
