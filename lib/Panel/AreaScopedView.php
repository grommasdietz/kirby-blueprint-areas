<?php

namespace GrommasDietz\Areas\Panel;

use Kirby\Cms\Page;

/**
 * Moves the links of a page or file view into a blueprint area.
 *
 * Kirby links pages and files to their views below `/pages`. Inside an
 * area, the same views live below `/{area}/pages`, for the subpages of the
 * area's page and for the files of that page and its subpages. The
 * breadcrumb starts below the area's page, as the area stands for it.
 */
trait AreaScopedView
{
    /**
     * Panel ID of the area, e.g. `office`
     */
    protected string $area;

    /**
     * The area's page, whose subpages and files open inside the area
     */
    protected Page $scope;

    /**
     * Prefixes a Panel path with the area when it points to a subpage of
     * the scope, or to a file of the scope or one of its subpages
     */
    protected function areaPath(string $path): string
    {
        $scope = '/pages/' . $this->scope->panel()->id();

        if (
            str_starts_with($path, $scope . '+') === true ||
            str_starts_with($path, $scope . '/files/') === true
        ) {
            return '/' . $this->area . $path;
        }

        return $path;
    }

    /**
     * Breadcrumb entries for the pages between the scope and the model,
     * linked inside the area
     *
     * @return list<array<string, mixed>>
     */
    protected function areaCrumbs(): array
    {
        $crumbs = [];
        $prefix = $this->scope->id() . '/';

        foreach ($this->model->parents()->flip() as $parent) {
            if (str_starts_with($parent->id(), $prefix) === false) {
                continue;
            }

            $crumbs[] = $this->areaLink($parent->panel()->crumb());
        }

        return $crumbs;
    }

    /**
     * Moves the `link` of a breadcrumb entry, tab or sibling into the area
     *
     * @template T of array<string, mixed>|null
     * @param T $item
     * @return T
     */
    protected function areaLink(array|null $item): array|null
    {
        if (is_string($item['link'] ?? null) === true) {
            $item['link'] = $this->areaPath($item['link']);
        }

        return $item;
    }

    /**
     * Moves the tab links of the view props into the area
     *
     * @param array<string, mixed> $props
     * @return array<string, mixed>
     */
    protected function areaProps(array $props): array
    {
        if (is_array($props['tabs'] ?? null) === true) {
            $props['tabs'] = array_map(
                fn (mixed $tab): mixed => is_array($tab) ? $this->areaLink($tab) : $tab,
                $props['tabs']
            );
        }

        if (is_array($props['tab'] ?? null) === true) {
            $props['tab'] = $this->areaLink($props['tab']);
        }

        return $props;
    }
}
