<?php

declare(strict_types = 1);

require_once __DIR__ . '/OpensModels.php';
require_once __DIR__ . '/OpenListField.php';
require_once __DIR__ . '/OpenPickerField.php';
require_once __DIR__ . '/OpenButtonsField.php';
require_once __DIR__ . '/DisclosureField.php';

\Kirby\Cms\App::plugin('tests/blueprint-areas-open-list-field', [
    'fields' => [
        'buttons'    => \Tests\BlueprintAreas\OpenButtonsField::class,
        'disclosure' => \Tests\BlueprintAreas\DisclosureField::class,
        'pagelist'   => \Tests\BlueprintAreas\OpenListField::class,
        'pagepicker' => \Tests\BlueprintAreas\OpenPickerField::class,
    ],
]);
