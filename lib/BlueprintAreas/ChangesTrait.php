<?php

namespace GrommasDietz\Areas\BlueprintAreas;

use Kirby\Cms\ModelWithContent;

trait ChangesTrait
{
    public static function changesSummary(): array
    {
        $areas = [];

        foreach (static::list() as $item) {
            $name = $item['id'];
            try {
                $count = static::countChanges($name);
            } catch (\Throwable) {
                continue;
            }

            $areas[] = [
                'id' => static::menuId($name),
                'count' => $count,
            ];
        }

        return [
            'areas' => $areas,
            'menuBadgeCount' => static::menuBadgeCount(),
        ];
    }

    public static function menuBadge(string $name): array|null
    {
        try {
            $count = static::countChanges($name);
        } catch (\Throwable) {
            // Optional metadata must not block navigation.
            return null;
        }

        if ($count === 0) {
            return null;
        }
        return static::menuBadgeCount()
            ? ['text' => (string)$count, 'theme' => 'notice']
            : ['text' => '', 'theme' => 'orange'];
    }

    private static function countChanges(string $name): int
    {
        $context = static::resolveAreaContext($name, self::AREA_OPERATION_READ);
        $model = $context['model'];
        $layout = $context['layout'];
        $fields = static::collectFields($layout);
        $fieldNames = array_keys($fields);

        $changesStored = static::valuesFromContent(static::changesContent($model) ?? [], $fieldNames);
        if ($changesStored === []) {
            return 0;
        }
        $latestContent = static::latestContent($model);
        $latestStored = static::valuesFromContent($latestContent, $fieldNames);
        $form = static::formForBlueprint($layout, $latestStored, $model);
        $baselineValues = $form->toFormValues();

        $form->fill(array_replace($latestStored, $changesStored));
        $currentValues = $form->toFormValues();

        $changed = [];
        foreach ($fieldNames as $fieldName) {
            $baseline = $baselineValues[$fieldName] ?? null;
            $current = $currentValues[$fieldName] ?? null;
            if ($baseline != $current) {
                $changed[$fieldName] = true;
            }
        }

        $exclude = [];
        if ($changed !== []) {
            $syncMap = static::syncMapFromFields($fields);
            foreach ($syncMap as $fieldName => $sync) {
                if (isset($changed[$sync])) {
                    $exclude[$fieldName] = true;
                }
            }
        }

        $count = 0;
        foreach ($changed as $fieldName => $value) {
            if (!isset($exclude[$fieldName])) {
                $count++;
            }
        }

        return $count;
    }

    public static function changesLock(ModelWithContent $model): array|null
    {
        $changes = $model->version('changes');
        $language = static::languageCode() ?? 'default';
        return $changes->lock($language)->toArray();
    }

    public static function changesLockForArea(string $name): array|null
    {
        $context = static::resolveAreaContext($name, self::AREA_OPERATION_READ);

        return static::changesLock($context['model']);
    }

    private static function latestContent(ModelWithContent $model): array
    {
        $language = static::languageCode();
        $latest = $model->version('latest');
        $content = $language ? $latest->read($language) : $latest->read();
        return is_array($content) ? $content : [];
    }

    private static function changesContent(ModelWithContent $model): array|null
    {
        $changes = $model->version('changes');
        $language = static::languageCode();
        $hasChanges = $language ? $changes->exists($language) : $changes->exists();
        if (!$hasChanges) {
            return null;
        }

        $content = $language ? $changes->read($language) : $changes->read();
        return is_array($content) ? $content : [];
    }

    private static function updateChanges(ModelWithContent $model, array $updates): void
    {
        if (empty($updates)) {
            return;
        }

        $changes = $model->version('changes');
        $language = static::languageCode();
        $hasChanges = $language ? $changes->exists($language) : $changes->exists();
        $content = $hasChanges ? static::readVersionContent($changes, $language) : [];

        foreach ($updates as $key => $value) {
            $content[$key] = $value;
        }

        static::writeChangesContent($changes, $language, $content, $hasChanges);
    }

    private static function clearChangesForFields(
        ModelWithContent $model,
        string $name,
        array $fieldNames
    ): void {
        $changes = $model->version('changes');
        $language = static::languageCode();
        $hasChanges = $language ? $changes->exists($language) : $changes->exists();
        if (!$hasChanges) {
            return;
        }

        $content = static::readVersionContent($changes, $language);

        foreach ($fieldNames as $fieldName) {
            $key = (string)$fieldName;
            unset($content[$key]);
        }

        // Kirby versions may include additional metadata keys (e.g. `uuid`)
        // that shouldn't keep the changes version (and its lock) alive.
        $reservedKeys = [
            'lock' => true,
            'uuid' => true,
        ];

        $hasOtherKeys = false;
        foreach (array_keys($content) as $key) {
            if (!isset($reservedKeys[$key])) {
                $hasOtherKeys = true;
                break;
            }
        }

        if (!$hasOtherKeys) {
            unset($content['lock'], $content['uuid']);
        }

        static::writeChangesContent($changes, $language, $content, true);
    }

    private static function readVersionContent(object $version, string|null $language): array
    {
        $content = $language ? $version->read($language) : $version->read();
        return is_array($content) ? $content : [];
    }

    private static function writeChangesContent(
        object $changes,
        string|null $language,
        array $content,
        bool $hasChanges
    ): void {
        if (empty($content)) {
            if ($hasChanges) {
                $language ? $changes->delete($language) : $changes->delete();
            }
            return;
        }

        if ($hasChanges) {
            $language ? $changes->replace($content, $language) : $changes->replace($content);
            return;
        }

        $language ? $changes->create($content, $language) : $changes->create($content);
    }

    private static function changesMeta(ModelWithContent $model): array
    {
        $changes = $model->version('changes');
        $language = static::languageCode();
        $hasChanges = $language ? $changes->exists($language) : $changes->exists();
        if (!$hasChanges) {
            return [
                'changesModified' => null,
                'changesBy' => null,
            ];
        }

        $lock = $changes->lock($language ?? 'default');
        $modified = $lock->modified('c', 'date');

        if ($modified === null) {
            $timestamp = $changes->modified($language ?? 'default');
            if (is_int($timestamp)) {
                $modified = date(DATE_ATOM, $timestamp);
            }
        }

        $by = null;
        $user = $lock->user();
        if ($user !== null) {
            $by = static::stringFromUser($user);
        }

        return [
            'changesModified' => $modified,
            'changesBy' => $by,
        ];
    }
}
