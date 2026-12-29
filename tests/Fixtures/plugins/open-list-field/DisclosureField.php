<?php

declare(strict_types = 1);

namespace Tests\BlueprintAreas;

use Kirby\Form\Field\InfoField;
use Kirby\Reflection\Attributes\Prop;

/**
 * A field with an `open` prop of its own meaning,
 * which the area's `open` mode must not reach
 */
final class DisclosureField extends InfoField
{
    #[Prop]
    protected bool $open = false;
}
