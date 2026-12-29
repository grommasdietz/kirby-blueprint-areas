<?php

namespace GrommasDietz\Areas\BlueprintAreas;

use GrommasDietz\Sudo\Sudo;
use Kirby\Blueprint\Blueprint;
use Kirby\Cms\App;
use Kirby\Cms\Helpers;
use Kirby\Cms\ModelWithContent;
use Kirby\Cms\User;
use Kirby\Exception\PermissionException;
use Kirby\Toolkit\Str;

trait AccessTrait
{
    /**
     * Cross-trait contract supplied by BlueprintsTrait. Declaring these
     * requirements keeps IDE/static analysis accurate while the public facade
     * remains composed from cohesive traits.
     */
    abstract public static function menuId(string $name): string;

    /**
     * Kirby Sudo's declaration for the area of a blueprint, from its `sudo`
     * keys. Kirby ignores it without Kirby Sudo.
     *
     * - `sudo: true` at the top locks the area as a whole until the user
     *   confirms it is them, and `sudo: strict` asks again on every visit.
     * - `sudo` on fields keeps the area open in Kirby Sudo's `values` mode.
     *   The area then leaves the values of locked fields out itself. A strict
     *   field makes the area strict, so its unlock ends when the user leaves.
     *
     * @return true|array{mode: 'area'|'values', strict: bool}|null
     */
    public static function sudoDeclaration(string $name): bool|array|null
    {
        $file = static::blueprintFile($name);
        if ($file === null) {
            return null;
        }

        $bp = static::readBlueprint($file);

        $declaration = match ($bp['sudo'] ?? null) {
            true => true,
            'strict' => ['mode' => 'area', 'strict' => true],
            default => null,
        };

        if ($declaration !== null) {
            return $declaration;
        }

        try {
            $fields = static::sudoFields(static::blueprintForArea($name, $bp, static::site()));
        } catch (\Throwable) {
            return null;
        }

        return $fields === [] ? null : [
            'mode' => 'values',
            'strict' => in_array('strict', $fields, true),
        ];
    }

    /**
     * With Kirby Sudo installed, the API routes of an area that the site
     * locks as a whole need sudo mode, and a strict area its own unlock.
     * Kirby's API answers a missing unlock with `423`. An area that only
     * protects some fields checks them in its view and routes instead.
     */
    public static function ensureSudo(string $name): void
    {
        $area = static::menuId($name);

        if (class_exists(Sudo::class) && Sudo::area($area) === 'area') {
            Sudo::ensure($area);
        }
    }

    /**
     * The fields of an area blueprint that set `sudo`, by lowercase name:
     * `true`, or `strict` for a strict unlock.
     *
     * @return array<string, true|'strict'>
     */
    private static function sudoFields(Blueprint $blueprint): array
    {
        $fields = [];

        foreach ($blueprint->fields() as $key => $props) {
            $level = is_array($props) ? ($props['sudo'] ?? null) : null;

            if ($level === true || $level === 'strict') {
                $fields[Str::lower((string)($props['name'] ?? $key))] = $level;
            }
        }

        return $fields;
    }

    /**
     * The fields whose values the current session may not see: a field with
     * `sudo: true` without sudo mode, and a strict field without the area's
     * strict unlock. None without Kirby Sudo, or when the site turned sudo
     * mode off for the area.
     *
     * @return array<string, true|'strict'>
     */
    private static function lockedSudoFields(string $name, Blueprint $blueprint): array
    {
        if (class_exists(Sudo::class) === false) {
            return [];
        }

        $area = static::menuId($name);
        $fields = Sudo::area($area) !== null ? static::sudoFields($blueprint) : [];

        if ($fields === []) {
            return [];
        }

        $unlocked = Sudo::active();
        $strictUnlocked = Sudo::active($area);

        return array_filter(
            $fields,
            static fn (bool|string $level): bool => $level === 'strict' ? $strictUnlocked === false : $unlocked === false,
        );
    }

    /**
     * Refuses a request that reads or changes a locked field. Kirby's API
     * answers `423`, and the user unlocks and tries again.
     *
     * @param list<string> $fieldNames
     */
    private static function ensureSudoFields(string $name, Blueprint $blueprint, array $fieldNames): void
    {
        $requested = array_intersect_key(
            static::lockedSudoFields($name, $blueprint),
            array_flip(array_map(static fn (string $field): string => Str::lower($field), $fieldNames)),
        );

        if ($requested !== []) {
            // A strict field needs the area's strict unlock, the others sudo mode.
            Sudo::ensure(in_array('strict', $requested, true) ? static::menuId($name) : null);
        }
    }

    /**
     * Leaves the values of locked fields out of an area view and shows
     * Kirby Sudo's locked placeholder in place of each locked field.
     *
     * @param array<string, true|'strict'> $locked
     * @param array<string, array<string, mixed>> $fieldProps
     * @return array<string, array<string, mixed>>
     */
    private static function sudoPlaceholders(array $locked, array $fieldProps): array
    {
        foreach ($locked as $field => $level) {
            if (isset($fieldProps[$field]) === false) {
                continue;
            }

            // Kirby Sudo 1.0 offers no placeholder, so the field stays out of the view.
            if (method_exists(Sudo::class, 'placeholder') === false) {
                unset($fieldProps[$field]);
                continue;
            }

            $fieldProps[$field] = Sudo::placeholder($field, $fieldProps[$field], $level === 'strict');
        }

        return $fieldProps;
    }

    private static function currentUser(): User|null
    {
        return App::instance()->user();
    }

    private static function accessRules(array $bp): array|bool|null
    {
        $options = $bp['options'] ?? null;
        $access = null;

        if (is_array($options) && array_key_exists('access', $options)) {
            $access = $options['access'];
        }

        if ($access === null && array_key_exists('access', $bp)) {
            $access = $bp['access'];
        }

        return is_array($access) || is_bool($access) ? $access : null;
    }

    private static function accessOverride(array $bp, User $user): bool|null
    {
        $rules = static::accessRules($bp);
        if ($rules === null || is_bool($rules)) {
            return $rules;
        }

        $role = $user->role()?->id();
        if (is_string($role) && array_key_exists($role, $rules)) {
            return (bool)$rules[$role];
        }

        if (array_key_exists('*', $rules)) {
            return (bool)$rules['*'];
        }

        return null;
    }

    /**
     * Kirby's native `access` permission of the area's Panel ID decides, as
     * for every other Panel area. The deprecated `areas` category still denies
     * until version 5 removes it.
     */
    private static function roleAreaPermission(User $user, string $areaId): bool|null
    {
        $permissions = $user->role()?->permissions();
        if ($permissions === null) {
            return null;
        }

        $menuId = static::menuId($areaId);
        if ($permissions->for('access', $menuId, true) === false) {
            return false;
        }

        if ($permissions->for('areas', $menuId, true) === false) {
            Helpers::deprecated(
                'The "areas" permission category of Blueprint Areas is deprecated and will be removed in version 5. Deny the area with "access.' . $menuId . '" instead.',
                'blueprint-areas-permissions'
            );

            return false;
        }

        return true;
    }

    private static function canReadModel(ModelWithContent $model): bool
    {
        if (method_exists($model, 'isAccessible')) {
            return $model->isAccessible() === true;
        }

        if (method_exists($model, 'isReadable') && $model->isReadable() !== true) {
            return false;
        }

        // Unknown/older model types may not define an access action. In that
        // case keep historical access instead of turning the missing action
        // into an implicit denial.
        return $model->guards()->isAvailable('access', true) === true;
    }

    private static function canUpdateModel(ModelWithContent $model): bool
    {
        return static::canReadModel($model) &&
            $model->guards()->isAvailable('update') === true;
    }

    private static function canAccessArea(ModelWithContent $model, array $bp, string $operation): bool
    {
        $user = static::currentUser();
        if ($user === null) {
            return false;
        }

        $areaId = $bp['name'] ?? null;
        if (is_string($areaId) && $areaId !== '') {
            $roleOverride = static::roleAreaPermission($user, $areaId);
            if ($roleOverride === false) {
                return false;
            }
        }

        $override = static::accessOverride($bp, $user);
        if ($override === false) {
            return false;
        }

        return match ($operation) {
            'read' => static::canReadModel($model),
            'update' => static::canUpdateModel($model),
            default => false,
        };
    }

    private static function requireAreaReadAccess(ModelWithContent $model, array $bp): void
    {
        if (!static::canAccessArea($model, $bp, 'read')) {
            throw new PermissionException('Not allowed');
        }
    }

    private static function requireAreaUpdateAccess(ModelWithContent $model, array $bp): void
    {
        if (!static::canAccessArea($model, $bp, 'update')) {
            throw new PermissionException('Not allowed');
        }
    }
}
