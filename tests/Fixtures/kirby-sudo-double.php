<?php

declare(strict_types = 1);

// Stands in for Kirby Sudo in tests, with the part of its contract Blueprint
// Areas uses: `Sudo::area()`, `Sudo::active()` and `Sudo::ensure()` with an
// area ID, and `Sudo::placeholder()`. It records the areas it was asked for.
// Load it only in a separate process, as it cannot be unloaded.

namespace GrommasDietz\Sudo\Exception {
    use Kirby\Exception\Exception;

    final class SudoRequiredException extends Exception
    {
        protected static string $defaultFallback = 'Confirm it is you to continue.';
        protected static int $defaultHttpCode = 423;
        protected static string $defaultKey = 'grommasdietz.sudo.required';
    }
}

namespace GrommasDietz\Sudo {
    final class Sudo
    {
        /** @var array<string, 'area'|'values'> How the site protects each area. */
        public static array $modes = [];

        /** @var list<string> Areas that need a strict unlock. */
        public static array $strict = [];

        /** @var list<string> Strict areas whose unlock the session holds. */
        public static array $scopes = [];
        public static bool $unlocked = false;

        /** @var list<string|null> */
        public static array $ensured = [];

        public static function area(string $id): string|null
        {
            return self::$modes[$id] ?? null;
        }

        public static function active(string|null $area = null): bool
        {
            if ($area !== null && self::area($area) === null) {
                return true;
            }

            if (self::$unlocked === false) {
                return false;
            }

            return $area === null || in_array($area, self::$strict, true) === false || in_array($area, self::$scopes, true);
        }

        public static function ensure(string|null $area = null): void
        {
            self::$ensured[] = $area;

            if (self::active($area) === false) {
                throw new Exception\SudoRequiredException();
            }
        }

        /** @return array<string, mixed> */
        public static function placeholder(string $name, array $props, bool $strict = false): array
        {
            return [
                'name' => $name,
                'type' => 'sudo',
                'label' => $props['label'] ?? null,
                'saveable' => false,
                'strictField' => $strict,
            ];
        }
    }
}
