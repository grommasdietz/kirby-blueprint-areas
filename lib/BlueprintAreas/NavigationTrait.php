<?php

namespace GrommasDietz\Areas\BlueprintAreas;

use GrommasDietz\Areas\Panel\AreaPageFileViewController;
use GrommasDietz\Areas\Panel\AreaPageViewController;
use Kirby\Blueprint\Blueprint;
use Kirby\Cms\App;
use Kirby\Cms\File;
use Kirby\Cms\Find;
use Kirby\Cms\ModelWithContent;
use Kirby\Cms\Page;
use Kirby\Exception\NotFoundException;
use Kirby\Form\Field;
use Kirby\Form\Field\ButtonsField;
use Kirby\Form\Field\ModelListField;
use Kirby\Form\Field\ModelPickerField;
use Kirby\Panel\Panel;

/**
 * Decides where an area opens the pages that its lists link to.
 *
 * - `view`: Kirby's own page view in the site area (default)
 * - `area`: the page view inside the area, for pages below the area's page
 * - `drawer`: a drawer, where a list field offers one, and the page view
 *   inside the area otherwise
 *
 * The mode is also the default `open` prop of the area's fields that link
 * to models, so a field that opens drawers, e.g. from another plugin,
 * follows the area.
 */
trait NavigationTrait
{
    public const string OPEN_VIEW = 'view';
    public const string OPEN_AREA = 'area';
    public const string OPEN_DRAWER = 'drawer';

    /**
     * The `open` mode of an area blueprint, `view` for missing or unknown values
     *
     * @param Blueprint|array<array-key, mixed> $blueprint
     */
    public static function openMode(Blueprint|array $blueprint): string
    {
        $open = $blueprint instanceof Blueprint
            ? $blueprint->__call('open')
            : ($blueprint['open'] ?? null);

        return match ($open) {
            self::OPEN_AREA, self::OPEN_DRAWER => $open,
            default => self::OPEN_VIEW,
        };
    }

    /**
     * Whether the blueprint asks for page views inside the area. The
     * routes exist from registration on. Whether a page opens there is
     * decided per request, by `pageView()` and `pageFileView()`.
     */
    public static function opensPagesInArea(string $name): bool
    {
        $file = static::blueprintFile($name);
        if ($file === null) {
            return false;
        }

        try {
            $props = Blueprint::extend(static::readBlueprint($file));
        } catch (\Throwable) {
            return false;
        }

        return static::openMode($props) !== self::OPEN_VIEW;
    }

    /**
     * The page whose subpages open inside the area: the area's model, if it
     * is a page and the area opens pages in `area` or `drawer` mode. A
     * site-backed area has none, as every page already belongs to the site.
     */
    private static function pageScope(ModelWithContent $model, Blueprint $blueprint): Page|null
    {
        if (static::openMode($blueprint) === self::OPEN_VIEW || $model instanceof Page === false) {
            return null;
        }

        return $model;
    }

    /**
     * Whether a page is a subpage of the scope. The scope itself is not:
     * the area shows its own blueprint for it.
     */
    private static function isBelowScope(Page $page, Page $scope): bool
    {
        return str_starts_with($page->id(), $scope->id() . '/');
    }

    /**
     * Adds the area's `open` mode to its fields that link to models and set none
     *
     * Only list, picker and buttons fields receive it, see `linksToModels()`.
     * Kirby's own versions ignore the prop, a plugin that opens their models
     * in drawers reads it. Other field types may use a prop of the same name
     * for something else and stay untouched.
     *
     * @param array<array-key, mixed> $tabs
     * @return array<array-key, mixed>
     */
    private static function withOpenDefaults(array $tabs, string $open): array
    {
        if ($open === self::OPEN_VIEW) {
            return $tabs;
        }

        foreach ($tabs as $tabName => $tab) {
            if (!is_array($tab) || !is_array($tab['columns'] ?? null)) {
                continue;
            }

            foreach ($tab['columns'] as $columnKey => $column) {
                if (!is_array($column) || !is_array($column['fields'] ?? null)) {
                    continue;
                }

                foreach ($column['fields'] as $fieldName => $field) {
                    if (
                        is_array($field) &&
                        array_key_exists('open', $field) === false &&
                        static::linksToModels($field['type'] ?? null)
                    ) {
                        $tabs[$tabName]['columns'][$columnKey]['fields'][$fieldName]['open'] = $open;
                    }
                }
            }
        }

        return $tabs;
    }

    /**
     * Whether a field type lists, picks or links to models: `pagelist`,
     * `filelist`, `pagepicker`, `filepicker`, `userpicker`, `buttons` and
     * the classes that plugins register in their place
     */
    private static function linksToModels(mixed $type): bool
    {
        if (!is_string($type)) {
            return false;
        }

        $class = Field::$types[$type] ?? null;
        if (!is_string($class)) {
            return false;
        }

        foreach ([ModelListField::class, ModelPickerField::class, ButtonsField::class] as $base) {
            if (is_a($class, $base, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The view of a subpage of the area's page, inside the area
     *
     * Pages outside the scope, and every page of an area without one, are
     * sent to their own view. The page view needs the same permissions as
     * in the site area, as its dialogs, drawers and dropdowns stay there.
     */
    public static function pageView(string $name, string $id): AreaPageViewController
    {
        $context = static::resolveAreaContext($name, self::AREA_OPERATION_READ);
        $scope = static::pageScope($context['model'], $context['blueprint']);
        $page = Find::page($id) ?? throw new NotFoundException(key: 'page.notFound', data: ['slug' => $id]);

        if ($scope === null || static::isBelowScope($page, $scope) === false) {
            static::goToNativeView($page);
        }

        App::instance()->panel()->access()->area('site', throws: true);

        return new AreaPageViewController(
            model: $page,
            area: static::menuId($name),
            scope: $scope
        );
    }

    /**
     * The view of a file of the area's page or one of its subpages, inside the area
     */
    public static function pageFileView(string $name, string $id, string $filename): AreaPageFileViewController
    {
        $context = static::resolveAreaContext($name, self::AREA_OPERATION_READ);
        $scope = static::pageScope($context['model'], $context['blueprint']);
        $file = Find::file('pages/' . $id, $filename) ?? throw new NotFoundException(key: 'file.notFound', data: ['filename' => $filename]);
        $page = $file->parent();

        if (
            $scope === null ||
            $page instanceof Page === false ||
            ($page->is($scope) === false && static::isBelowScope($page, $scope) === false)
        ) {
            static::goToNativeView($file);
        }

        App::instance()->panel()->access()->area('site', throws: true);

        return new AreaPageFileViewController(
            model: $file,
            area: static::menuId($name),
            scope: $scope
        );
    }

    /**
     * Redirects to the model's own view and keeps the selected tab
     */
    private static function goToNativeView(Page|File $model): never
    {
        $url = $model->panel()->url(true);
        $tab = App::instance()->request()->get('tab');

        if (is_string($tab) && $tab !== '') {
            $url .= '?' . http_build_query(['tab' => $tab]);
        }

        Panel::go($url);

        // Panel::go() always throws its redirect
        throw new \LogicException('The Panel redirect was not thrown');
    }
}
