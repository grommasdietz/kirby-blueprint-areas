<?php

namespace GrommasDietz\Areas\BlueprintAreas;

use Kirby\Api\Api as KirbyApi;
use Kirby\Blueprint\Blueprint;
use Kirby\Cms\App;
use Kirby\Cms\ModelWithContent;
use Kirby\Cms\Page;
use Kirby\Cms\Site;
use Kirby\Exception\NotFoundException;
use Kirby\Form\Field;
use Kirby\Form\Field\ModelListField;
use Kirby\Panel\Controller\Dialog\FieldDialogController;
use Kirby\Panel\Controller\Drawer\FieldDrawerController;
use Kirby\Panel\Ui\Button\LanguagesButton;
use Kirby\Panel\Ui\Button\OpenButton;
use Kirby\Panel\Ui\Button\PageStatusButton;
use Kirby\Panel\Ui\Button\PreviewButton;
use Kirby\Panel\Ui\Button\SettingsButton;
use Kirby\Panel\Ui\Button\VersionsButton;
use Kirby\Panel\Ui\Button\ViewButton;
use Kirby\Toolkit\Str;

trait ViewTrait
{
    public static function view(string $name): array
    {
        $context = static::resolveAreaContext($name, self::AREA_OPERATION_READ);
        $file = $context['file'];
        $bp = $context['props'];
        $model = $context['model'];
        $blueprint = $context['blueprint'];
        $layout = $context['layout'];

        $fields = static::collectFields($layout);
        $fieldNames = array_keys($fields);
        $latestStored = static::valuesFromContent(static::latestContent($model), $fieldNames);

        $form = static::formForBlueprint($layout, $latestStored, $model);
        $locked = static::lockedSudoFields($name, $blueprint);
        $fieldProps = static::sudoPlaceholders($locked, $form->toProps());
        $baselineValues = $form->toFormValues();
        $fieldSync = static::syncMapFromFields($fields);
        foreach ($layout['tabs'] as &$tab) {
            foreach ($tab['columns'] as &$column) {
                $column['fields'] = array_intersect_key($fieldProps, array_change_key_case($column['fields'] ?? [], CASE_LOWER));
                if (static::canUpdateModel($model) === false) {
                    foreach ($column['fields'] as &$field) {
                        $field['disabled'] = true;
                        if (in_array($field['type'] ?? null, ['pagelist', 'filelist'], true)) {
                            $field['type'] = 'gd-readonly-' . $field['type'];
                        }
                    }
                    unset($field);
                }
            }
            unset($column);
        }
        unset($tab);

        $currentValues = $baselineValues;
        $hasChanges = false;
        $changesContent = static::changesContent($model);
        if (is_array($changesContent)) {
            $changesStored = static::valuesFromContent($changesContent, $fieldNames);
            if (!empty($changesStored)) {
                $hasChanges = static::storedValuesDiffer($latestStored, $changesStored);
                $form->fill(array_replace($latestStored, $changesStored));
                $currentValues = $form->toFormValues();
            }
        }

        // Locked fields send no value, neither saved nor unsaved.
        foreach (array_keys($locked) as $field) {
            unset($baselineValues[$field], $currentValues[$field]);
        }

        $fieldSync = array_filter(
            $fieldSync,
            static fn (mixed $source, string $field): bool => isset($locked[$field]) === false && (is_string($source) === false || isset($locked[$source]) === false),
            ARRAY_FILTER_USE_BOTH,
        );

        $modelPath = static::modelApiPath($model);

        return [
            'id' => $name,
            'title' => $blueprint->title(),
            'icon' => static::resolveIcon($bp, $blueprint, $model),
            'layout' => $layout,
            'fieldProps' => $fieldProps,
            'fieldSync' => $fieldSync,
            'values' => $currentValues,
            'baseline' => $baselineValues,
            'buttons' => static::viewButtons($blueprint, $model, static::viewId($name)),
            'meta' => array_merge(static::viewMeta($model), static::changesMeta($model), [
                'menuId' => static::menuId($name),
                'blueprintPath' => static::blueprintDisplayPath($file),
                'isEmpty' => static::blueprintIsEmpty($layout),
                'hasChanges' => $hasChanges,
                'modelPath' => $modelPath,
                'menuBadgeCount' => static::menuBadgeCount(),
                'canUpdate' => static::canUpdateModel($model),
            ]),
        ];
    }

    public static function save(string $name, array $values): array
    {
        $context = static::resolveAreaContext($name, self::AREA_OPERATION_UPDATE);
        $model = $context['model'];
        $layout = $context['layout'];
        $values = static::filterValuesForLayout($layout, $values);
        static::ensureSudoFields($name, $context['blueprint'], array_keys($values));

        if ($values === []) {
            return static::view($name);
        }

        $fields = static::collectFields($layout);
        $latestStored = static::valuesFromContent(
            static::latestContent($model),
            array_keys($fields)
        );

        // Normalize and validate against the area's current model values, but
        // persist only keys that were actually submitted for this area request.
        $form = static::formForBlueprint($layout, $latestStored, $model);
        $form->submit($values, false);
        $form->validate();

        $stored = $form->toStoredValues();
        $updates = static::submittedStoredValues($stored, array_keys($values));

        if ($updates !== []) {
            $model = $model->update(
                static::storedValues($updates),
                static::languageCode()
            );
        }

        // A partial API publish must not discard unrelated pending fields from
        // the same area. The Panel submits the complete area and therefore still
        // clears the complete area scope during its regular publish flow.
        static::clearChangesForFields($model, $name, array_keys($values));

        return static::view($name);
    }

    public static function draft(string $name, array $values): array
    {
        $context = static::resolveAreaContext($name, self::AREA_OPERATION_UPDATE);
        $model = $context['model'];
        $layout = $context['layout'];
        $values = static::filterValuesForLayout($layout, $values);
        static::ensureSudoFields($name, $context['blueprint'], array_keys($values));
        $fields = static::collectFields($layout);
        $fieldNames = array_keys($fields);
        $latestStored = static::valuesFromContent(static::latestContent($model), $fieldNames);

        // Build a baseline form so we can compare against normalized stored values.
        $baselineForm = static::formForBlueprint($layout, $latestStored, $model);
        $baselineStored = $baselineForm->toStoredValues();

        $form = static::formForBlueprint($layout, $latestStored, $model);
        $form = $form->submit($values, false);
        $stored = $form->toStoredValues();
        $changed = [];
        $unchanged = [];

        foreach (array_keys($values) as $fieldName) {
            $fieldName = Str::lower((string)$fieldName);
            if (!isset($fields[$fieldName]) || !array_key_exists($fieldName, $stored)) {
                continue;
            }

            $baselineValue = $baselineStored[$fieldName] ?? null;
            $currentValue = $stored[$fieldName];

            if (json_encode($baselineValue) === json_encode($currentValue)) {
                $unchanged[] = $fieldName;
            } else {
                $changed[$fieldName] = $currentValue;
            }
        }

        if (!empty($unchanged)) {
            static::clearChangesForFields($model, $name, $unchanged);
        }

        if (!empty($changed)) {
            static::updateChanges($model, static::storedValues($changed));
        }

        return ['success' => true];
    }

    public static function discard(string $name): array
    {
        $context = static::resolveAreaContext($name, self::AREA_OPERATION_UPDATE);
        $model = $context['model'];
        $layout = $context['layout'];
        $fieldNames = array_keys(static::collectFields($layout));
        static::clearChangesForFields($model, $name, $fieldNames);

        return static::view($name);
    }

    /**
     * Creates Kirby's native field dialog controller for an area field.
     *
     * The Panel route passes the full field API endpoint after `/dialogs/`;
     * only the remaining field route path is passed to Kirby's controller.
     */
    public static function fieldDialog(
        string $name,
        string $fieldName,
        string|null $path = null
    ): FieldDialogController {
        return new FieldDialogController(
            field: static::fieldForPanelController($name, $fieldName),
            path: $path
        );
    }

    /**
     * Creates Kirby's native field drawer controller for an area field.
     */
    public static function fieldDrawer(
        string $name,
        string $fieldName,
        string|null $path = null
    ): FieldDrawerController {
        return new FieldDrawerController(
            field: static::fieldForPanelController($name, $fieldName),
            path: $path
        );
    }

    /**
     * Resolves the area field in the current request context and applies the
     * same area, model and Sudo checks as the field API proxy.
     *
     * Dialog/drawer GET requests need read access. POST requests submit the
     * dialog/drawer and therefore also require update access.
     */
    private static function fieldForPanelController(
        string $name,
        string $fieldName
    ): Field {
        static::ensureSudo($name);

        $method = strtoupper(App::instance()->request()->method());
        $operation = $method === 'POST'
            ? self::AREA_OPERATION_UPDATE
            : self::AREA_OPERATION_READ;

        $context = static::resolveAreaContext($name, $operation);
        static::ensureSudoFields($name, $context['blueprint'], [$fieldName]);

        try {
            return static::formForAreaContext($context, true)
                ->field(Str::lower($fieldName));
        } catch (NotFoundException $exception) {
            throw new NotFoundException(
                message: 'Field not found',
                previous: $exception
            );
        }
    }

    public static function fieldApi(
        string $name,
        string $fieldName,
        string|null $path,
        KirbyApi $api
    ): mixed {
        $context = static::resolveAreaContext($name, self::AREA_OPERATION_READ);
        static::ensureSudoFields($name, $context['blueprint'], [$fieldName]);
        $form = static::formForAreaContext($context, true);

        try {
            $field = $form->field(Str::lower($fieldName));
        } catch (NotFoundException $exception) {
            throw new NotFoundException(
                message: 'Field not found',
                previous: $exception
            );
        }

        $result = static::callProxyApi(
            $context,
            $field->api(),
            $path,
            $api,
            'field',
            $field
        );
        if (
            $field instanceof ModelListField &&
            static::canUpdateModel($context['model']) === false &&
            trim($path ?? '', '/') === '' &&
            is_array($result)
        ) {
            foreach (['add', 'upload', 'sortable'] as $capability) {
                if (array_key_exists($capability, $result)) {
                    $result[$capability] = false;
                }
            }
            foreach ($result['models'] ?? [] as $index => $item) {
                $result['models'][$index]['permissions'] = array_fill_keys(array_keys($item['permissions'] ?? []), false);
            }
        }
        return $result;
    }

    public static function section(string $name, string $sectionName): array
    {
        $context = static::resolveAreaContext($name, self::AREA_OPERATION_READ);
        static::ensureSudoFields($name, $context['blueprint'], [$sectionName]);
        try {
            $field = static::formForAreaContext($context)->field(Str::lower($sectionName));
        } catch (NotFoundException $exception) {
            throw new NotFoundException(message: 'Section not found', previous: $exception);
        }
        $props = $field->props();
        if (static::canUpdateModel($context['model']) === false) {
            $props['disabled'] = true;
        }
        return $props;
    }

    public static function sectionApi(
        string $name,
        string $sectionName,
        string|null $path,
        KirbyApi $api
    ): mixed {
        return static::fieldApi($name, $sectionName, $path, $api);
    }

    private static function viewMeta(ModelWithContent $model): array
    {
        $modified = null;
        if (method_exists($model, 'modified')) {
            /** @var object{modified: callable(): int|string|null} $model */
            $modified = $model->modified();
        }
        $lastSavedAt = null;
        if (is_int($modified)) {
            $lastSavedAt = date(DATE_ATOM, $modified);
        } elseif (is_string($modified) && $modified !== '') {
            $lastSavedAt = $modified;
        }

        $lastSavedBy = null;
        if (method_exists($model, 'modifiedBy')) {
            /** @var object{modifiedBy: callable(): mixed} $model */
            $by = $model->modifiedBy();
            if (is_object($by)) {
                $lastSavedBy = static::stringFromUser($by);
            } elseif (is_string($by) && $by !== '') {
                $lastSavedBy = $by;
            }
        }

        return [
            'lastSavedAt' => $lastSavedAt,
            'lastSavedBy' => $lastSavedBy,
        ];
    }

    private static function viewButtons(
        Blueprint $blueprint,
        ModelWithContent $model,
        string $viewId
    ): array {
        $buttons = $blueprint->buttons();

        if ($buttons === null) {
            return static::defaultLanguageButton($model);
        }

        if ($buttons === false) {
            return [];
        }

        if (is_array($buttons)) {
            if ($buttons === []) {
                return [];
            }

            $resolved = [];
            $separate = false;
            foreach ($buttons as $key => $button) {
                // As in Kirby, `-` starts a new group. Buttons can be missing
                // for a model, so skip a separator that has none on one side.
                if ($button === '-') {
                    $separate = $resolved !== [];
                    continue;
                }

                $resolvedButton = static::resolveButton(
                    $button,
                    is_string($key) ? $key : null,
                    $model,
                    $viewId
                );
                if ($resolvedButton === null) {
                    continue;
                }

                if ($separate) {
                    $resolved[] = '-';
                    $separate = false;
                }

                $resolved[] = $resolvedButton;
            }

            return $resolved;
        }

        return static::defaultLanguageButton($model);
    }

    private static function defaultLanguageButton(ModelWithContent $model): array
    {
        $button = static::languageButton($model);
        return $button === null ? [] : [$button];
    }

    private static function languageButton(ModelWithContent $model): array|null
    {
        if (!class_exists(LanguagesButton::class)) {
            return null;
        }

        $button = (new LanguagesButton($model))->render();
        return is_array($button) ? $button : null;
    }

    private static function resolveButton(
        array|bool|string|null $button,
        string|null $name,
        ModelWithContent $model,
        string $viewId
    ): array|null {
        if ($button === false) {
            return null;
        }

        if ($button === true) {
            $button = $name;
        }

        if (is_string($button)) {
            if ($builtin = static::builtinButton($button, $model)) {
                return $builtin;
            }

            $preferredView = static::modelViewId($model, $viewId);
            return ViewButton::factory(
                true,
                $name ?? $button,
                $preferredView,
                $model
            )?->render();
        }

        if (is_array($button)) {
            return ViewButton::factory($button, $name, $viewId, $model)?->render();
        }

        return null;
    }

    private static function builtinButton(string $name, ModelWithContent $model): array|null
    {
        return match (Str::lower($name)) {
            'open' => static::openButton($model),
            'preview' => static::previewButton($model),
            'settings' => static::settingsButton($model),
            'status' => static::statusButton($model),
            'versions' => static::versionsButton($model),
            'languages' => static::languageButton($model),
            default => null,
        };
    }

    private static function openButton(ModelWithContent $model): array|null
    {
        if ($model instanceof Page === false && $model instanceof Site === false) {
            return null;
        }

        $modelWithPreview = $model;

        $link = $modelWithPreview->previewUrl('latest');
        if ($link === null) {
            return null;
        }

        return static::ensureComponent(
            (new OpenButton($link))->render(),
            'k-open-view-button'
        );
    }

    private static function previewButton(ModelWithContent $model): array|null
    {
        if ($model instanceof Page === false && $model instanceof Site === false) {
            return null;
        }

        $modelWithPreview = $model;

        if ($modelWithPreview->previewUrl() === null) {
            return null;
        }

        $panel = $model->panel();
        $link = $panel->url(true) . '/preview/form';
        return static::ensureComponent(
            (new PreviewButton($link))->render(),
            'k-preview-view-button'
        );
    }

    private static function settingsButton(ModelWithContent $model): array|null
    {
        return static::ensureComponent(
            (new SettingsButton($model))->render(),
            'k-settings-view-button'
        );
    }

    private static function statusButton(ModelWithContent $model): array|null
    {
        if ($model instanceof Page === false) {
            return null;
        }

        return static::ensureComponent(
            (new PageStatusButton($model))->render(),
            'k-status-view-button'
        );
    }

    private static function versionsButton(ModelWithContent $model): array|null
    {
        return static::ensureComponent(
            (new VersionsButton(model: $model))->render(),
            'k-versions-view-button'
        );
    }

    private static function modelViewId(ModelWithContent $model, string $default): string
    {
        if ($model instanceof Site) {
            return 'site';
        }

        if ($model instanceof Page) {
            return 'page';
        }

        return $default;
    }

    private static function ensureComponent(array|null $button, string $component): array|null
    {
        if ($button === null) {
            return null;
        }

        $button['component'] = $component;
        return $button;
    }

    private static function stringFromUser(object $user): string|null
    {
        // User::name() returns a Field object in Kirby 5
        if (method_exists($user, 'name')) {
            $name = $user->name();
            $nameString = static::stringFromValue($name);
            if ($nameString !== null && $nameString !== '') {
                return $nameString;
            }
        }

        if (method_exists($user, 'email')) {
            $email = $user->email();
            $emailString = static::stringFromValue($email);
            if ($emailString !== null && $emailString !== '') {
                return $emailString;
            }
        }

        return null;
    }

    private static function stringFromValue(mixed $value): string|null
    {
        if (is_string($value)) {
            return $value;
        }

        // Handle Kirby Field objects which have a value() method
        if (is_object($value) && method_exists($value, 'value')) {
            $value = $value->value();
            return is_string($value) ? $value : null;
        }

        return null;
    }
}
