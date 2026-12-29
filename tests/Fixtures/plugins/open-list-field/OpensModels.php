<?php

declare(strict_types = 1);

namespace Tests\BlueprintAreas;

use Kirby\Reflection\Attributes\Prop;

/**
 * The `open` prop of a field that links to models,
 * like a plugin that opens models in drawers would add it
 */
trait OpensModels
{
    /**
     * `view` or `drawer`
     */
    #[Prop]
    protected string $open = 'view';
}
