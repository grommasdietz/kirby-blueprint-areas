<?php

use Kirby\Api\Api as KirbyApi;
use Kirby\Cms\App;
use Kirby\Cms\Permissions;
use Kirby\Exception\Exception as KirbyException;
use Kirby\Exception\NotFoundException;
use Kirby\Filesystem\F;
use GrommasDietz\Areas\BlueprintAreas;
use GrommasDietz\Areas\Panel\AreaPageFileViewController;
use GrommasDietz\Areas\Panel\AreaPageViewController;

// Ensure plugin classes are available when installed as a zip/submodule (no Composer autoload)
F::loadClasses([
    'GrommasDietz\\Areas\\BlueprintAreas'                   => 'lib/BlueprintAreas.php',
    'GrommasDietz\\Areas\\Panel\\AreaScopedView'            => 'lib/Panel/AreaScopedView.php',
    'GrommasDietz\\Areas\\Panel\\AreaPageViewController'     => 'lib/Panel/AreaPageViewController.php',
    'GrommasDietz\\Areas\\Panel\\AreaPageFileViewController' => 'lib/Panel/AreaPageFileViewController.php',
], __DIR__);

$methodNotAllowed = function (): never {
    throw new KirbyException(
        message: 'Method not allowed',
        httpCode: 405
    );
};

$saveArea = function (string $name): array {
    BlueprintAreas::ensureSudo($name);

    /**
     * Kirby binds API route actions to the API instance.
     *
     * @var KirbyApi $this
     * @psalm-suppress InvalidScope
     */
    return BlueprintAreas::save(
        $name,
        BlueprintAreas::requestValues($this->requestBody())
    );
};

$draftArea = function (string $name): array {
    BlueprintAreas::ensureSudo($name);

    /**
     * Kirby binds API route actions to the API instance.
     *
     * @var KirbyApi $this
     * @psalm-suppress InvalidScope
     */
    return BlueprintAreas::draft(
        $name,
        BlueprintAreas::requestValues($this->requestBody())
    );
};

// One panel area per area blueprint, from site/blueprints/areas/*.yml and
// plugin-registered `areas/<name>` blueprints.
$registerAreas = function (): array {
    $opts = BlueprintAreas::options();
    $panel = $opts['panel'] ?? [];

    $menuEnabled = ($panel['enabled'] ?? true) === true;
    BlueprintAreas::beginAreaRegistration();
    $registered = BlueprintAreas::listForRegistration();

    // Kirby registers each area's native `access` permission. The deprecated
    // `areas` category stays registered until version 5, because Kirby only
    // logs an unregistered category and `areas: "*": false` would then allow.
    $areaPermissions = [];
    foreach ($registered as $item) {
        $areaPermissions[BlueprintAreas::menuId($item['id'])] = true;
    }

    $existingPermissions = Permissions::$extendedActions['areas'] ?? [];
    if (!is_array($existingPermissions)) {
        $existingPermissions = [];
    }

    Permissions::$extendedActions['areas'] = [
        ...$existingPermissions,
        ...$areaPermissions,
    ];

    $areas = [];
    foreach ($registered as $item) {
        $slug = $item['id'];
        $areaId = BlueprintAreas::menuId($slug);

        $areas[$areaId] = function () use ($areaId, $slug, $menuEnabled): array {
            $views = [
                [
                    'pattern' => $areaId,
                    'action'  => function () use ($slug): array {
                        $view = BlueprintAreas::view($slug);
                        if (empty($view)) {
                            throw new NotFoundException('Blueprint not found');
                        }

                        return [
                            'title' => BlueprintAreas::title($slug),
                            'component' => 'k-areas-view',
                            'props' => [
                                'area' => $view,
                                'api' => 'grommasdietz/blueprint-areas/blueprints/' . $slug,
                                'lock' => BlueprintAreas::changesLockForArea($slug),
                                'versions' => [
                                    'latest' => $view['baseline'] ?? [],
                                    'changes' => $view['values'] ?? [],
                                ],
                            ],
                        ];
                    }
                ],
            ];

            // `open: area` and `open: drawer` show the subpages of the area's
            // page, and the files of that page and its subpages, inside the
            // area, e.g. /panel/office/pages/office+clients+acme.
            if (BlueprintAreas::opensPagesInArea($slug)) {
                $views[] = [
                    'pattern' => $areaId . '/pages/(:any)',
                    'action'  => function (string $id) use ($slug): AreaPageViewController {
                        return BlueprintAreas::pageView($slug, $id);
                    },
                ];
                $views[] = [
                    'pattern' => $areaId . '/pages/(:any)/files/(:any)',
                    'action'  => function (string $id, string $filename) use ($slug): AreaPageFileViewController {
                        return BlueprintAreas::pageFileView($slug, $id, $filename);
                    },
                ];
            }

            return [
                'label' => BlueprintAreas::title($slug),
                'icon'  => BlueprintAreas::icon($slug),
                // `sudo` in the blueprint, at the top or on fields, protects the area with Kirby Sudo.
                'sudo'  => BlueprintAreas::sudoDeclaration($slug),
                // Kirby takes the badge from the menu callback in the initial
                // menu and when the Panel refreshes it after content changes.
                'menu'  => function () use ($menuEnabled, $slug): array|bool {
                    if ($menuEnabled !== true || BlueprintAreas::canAccess($slug) === false) {
                        return false;
                    }

                    $badge = BlueprintAreas::menuBadge($slug);
                    return $badge !== null ? ['badge' => $badge] : true;
                },
                'link'  => $areaId,
                // Field dialogs and drawers use the field's complete API
                // endpoint as their Panel route, e.g.
                // /panel/dialogs/grommasdietz/blueprint-areas/blueprints/office/fields/clients/create.
                'dialogs' => [
                    'fields' => [
                        'pattern' => 'grommasdietz/blueprint-areas/blueprints/' . $slug . '/fields/(:any)/(:all?)',
                        'action'  => function (string $fieldName, string|null $path = null) use ($slug) {
                            return BlueprintAreas::fieldDialog($slug, $fieldName, $path);
                        },
                    ],
                ],
                'drawers' => [
                    'fields' => [
                        'pattern' => 'grommasdietz/blueprint-areas/blueprints/' . $slug . '/fields/(:any)/(:all?)',
                        'action'  => function (string $fieldName, string|null $path = null) use ($slug) {
                            return BlueprintAreas::fieldDrawer($slug, $fieldName, $path);
                        },
                    ],
                ],
                'views' => $views,
            ];
        };
    }

    BlueprintAreas::completeAreaRegistration(array_keys($areas), array_keys($areaPermissions));

    return $areas;
};

App::plugin('grommasdietz/blueprint-areas', [
    'options' => BlueprintAreas::defaultOptions(),

    // Authenticated API routes with operation-aware model authorization
    'api' => [
        'routes' => [
            [
                'pattern' => 'grommasdietz/blueprint-areas/blueprints',
                'auth'    => true,
                'action'  => fn () => BlueprintAreas::list(),
            ],
            [
                'pattern' => 'grommasdietz/blueprint-areas/blueprints/(:any)',
                'auth'    => true,
                'action'  => function (string $name): array {
                    BlueprintAreas::ensureSudo($name);

                    return BlueprintAreas::view($name);
                },
            ],
            [
                'pattern' => 'grommasdietz/blueprint-areas/blueprints/(:any)',
                'method'  => 'POST',
                'auth'    => true,
                'action'  => $saveArea,
            ],
            [
                'pattern' => 'grommasdietz/blueprint-areas/blueprints/(:any)/save',
                'method'  => 'POST',
                'auth'    => true,
                'action'  => $draftArea,
            ],
            [
                'pattern' => 'grommasdietz/blueprint-areas/blueprints/(:any)/publish',
                'method'  => 'POST',
                'auth'    => true,
                'action'  => $saveArea,
            ],
            [
                'pattern' => 'grommasdietz/blueprint-areas/blueprints/(:any)/discard',
                'method'  => 'POST',
                'auth'    => true,
                'action'  => function (string $name): array {
                    BlueprintAreas::ensureSudo($name);

                    return BlueprintAreas::discard($name);
                },
            ],
            [
                'pattern' => 'grommasdietz/blueprint-areas/changes',
                'auth'    => true,
                'action'  => fn () => BlueprintAreas::changesSummary(),
            ],
            // Explicit fallbacks distinguish known resources from unknown routes.
            // Kirby's router otherwise reports a method mismatch as a generic 404.
            [
                'pattern' => 'grommasdietz/blueprint-areas/blueprints',
                'method'  => 'ALL',
                'auth'    => true,
                'action'  => $methodNotAllowed,
            ],
            [
                'pattern' => 'grommasdietz/blueprint-areas/blueprints/(:any)',
                'method'  => 'ALL',
                'auth'    => true,
                'action'  => $methodNotAllowed,
            ],
            [
                'pattern' => 'grommasdietz/blueprint-areas/blueprints/(:any)/save',
                'method'  => 'ALL',
                'auth'    => true,
                'action'  => $methodNotAllowed,
            ],
            [
                'pattern' => 'grommasdietz/blueprint-areas/blueprints/(:any)/publish',
                'method'  => 'ALL',
                'auth'    => true,
                'action'  => $methodNotAllowed,
            ],
            [
                'pattern' => 'grommasdietz/blueprint-areas/blueprints/(:any)/discard',
                'method'  => 'ALL',
                'auth'    => true,
                'action'  => $methodNotAllowed,
            ],
            [
                'pattern' => 'grommasdietz/blueprint-areas/changes',
                'method'  => 'ALL',
                'auth'    => true,
                'action'  => $methodNotAllowed,
            ],
            [
                'pattern' => 'grommasdietz/blueprint-areas/blueprints/(:any)/sections/(:any)',
                'method'  => 'GET',
                'auth'    => true,
                'action'  => function (string $name, string $section): array {
                    BlueprintAreas::ensureSudo($name);

                    return BlueprintAreas::section($name, $section);
                },
            ],
            [
                'pattern' => 'grommasdietz/blueprint-areas/blueprints/(:any)/sections/(:any)/(:all?)',
                'method'  => 'ALL',
                'auth'    => true,
                'action'  => function (string $name, string $section, string|null $path = null): mixed {
                    BlueprintAreas::ensureSudo($name);

                    /**
                     * Kirby binds API route actions to the API instance.
                     *
                     * @psalm-suppress InvalidScope
                     */
                    return BlueprintAreas::sectionApi($name, $section, $path, $this);
                },
            ],
            [
                'pattern' => 'grommasdietz/blueprint-areas/blueprints/(:any)/fields/(:any)/(:all?)',
                'method'  => 'ALL',
                'auth'    => true,
                'action'  => function (string $name, string $field, string|null $path = null): mixed {
                    BlueprintAreas::ensureSudo($name);

                    /**
                     * Kirby binds API route actions to the API instance.
                     *
                     * @psalm-suppress InvalidScope
                     */
                    return BlueprintAreas::fieldApi($name, $field, $path, $this);
                },
            ],
        ],
    ],

    // Register areas once all plugins are loaded, so plugin-registered
    // `areas/<name>` blueprints are discovered too.
    'hooks' => [
        'system.loadPlugins:after' => function () use ($registerAreas): void {
            /**
             * Kirby binds hook callbacks to the App instance.
             *
             * @var App $this
             * @psalm-suppress InvalidScope
             */
            $this->extend(['areas' => $registerAreas()], $this->plugin('grommasdietz/blueprint-areas'));
        },
    ],
]);
