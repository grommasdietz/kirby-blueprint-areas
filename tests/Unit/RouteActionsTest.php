<?php

declare(strict_types = 1);

namespace GrommasDietz\Areas\Tests\Unit;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Kirby's router binds every route action to an object, the Panel's views
 * and Kirby's API routes included. A static closure cannot be bound, so such
 * a route fails before its action runs.
 */
final class RouteActionsTest extends TestCase
{
    /** Folders with installed or generated code, at any depth. */
    private const array SKIPPED = [
        '.git', 'accounts', 'build', 'cache', 'kirby', 'media', 'node_modules',
        'playwright-report', 'sessions', 'test-results', 'vendor',
    ];

    public function testRouteActionsAreNotStaticClosures(): void
    {
        $root = dirname(__DIR__, 2);
        $files = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            static fn (SplFileInfo $file): bool => $file->isDir()
                ? in_array($file->getFilename(), self::SKIPPED, true) === false
                : $file->getExtension() === 'php',
        ));
        $static = [];

        foreach ($files as $file) {
            // A linked plugin folder in the playground is not followed.
            if ($file->isFile() === false || $file->isLink()) {
                continue;
            }

            $source = (string)file_get_contents($file->getPathname());

            if (preg_match('/[\'"]action[\'"]\s*=>\s*static\s+(?:fn|function)\b/', $source) === 1) {
                $static[] = substr($file->getPathname(), strlen($root) + 1);
            }
        }

        self::assertSame([], $static, 'Use `fn` or `function` for route actions, not a static closure.');
    }
}
