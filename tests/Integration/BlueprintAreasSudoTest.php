<?php

declare(strict_types = 1);

namespace GrommasDietz\Areas\Tests\Integration;

use GrommasDietz\Areas\BlueprintAreas;
use GrommasDietz\Areas\Tests\TestCase;
use GrommasDietz\Sudo\Exception\SudoRequiredException;
use GrommasDietz\Sudo\Sudo;
use Kirby\Filesystem\Dir;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * With Kirby Sudo installed, `sudo` in an area blueprint protects the whole
 * area or single fields until the user confirms it is them. Without Kirby
 * Sudo, nothing changes.
 */
final class BlueprintAreasSudoTest extends TestCase
{
    private const ROOT = 'grommasdietz/blueprint-areas/blueprints/';

    private string $root;

    /** @var array<string, string|false> */
    private array $content = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = sys_get_temp_dir() . '/areas-sudo-' . uniqid();
        Dir::make($this->root, true);

        $fields = "fields:\n  note:\n    type: text\n";
        file_put_contents($this->root . '/vault.yml', "title: Vault\nsudo: true\n" . $fields);
        file_put_contents($this->root . '/ledger.yml', "title: Ledger\nsudo: strict\n" . $fields);
        file_put_contents($this->root . '/notes.yml', "title: Notes\n" . $fields);
        // Kirby Sudo's `values` mode comes from protected fields, never from the top.
        file_put_contents($this->root . '/journal.yml', "title: Journal\nsudo: values\n" . $fields);
        file_put_contents($this->root . '/settings.yml', implode("\n", [
            'title: Settings',
            'fields:',
            '  note:',
            '    type: text',
            '  apikey:',
            '    type: text',
            '    label: API key',
            '    sudo: true',
            '',
        ]));
        file_put_contents($this->root . '/bank.yml', implode("\n", [
            'title: Bank',
            'fields:',
            '  note:',
            '    type: text',
            '  apikey:',
            '    type: text',
            '    sudo: true',
            '  iban:',
            '    type: text',
            '    label: IBAN',
            '    sudo: strict',
            '',
        ]));

        // The areas save to the playground site, which other tests read too.
        foreach (glob(dirname(__DIR__, 2) . '/playground/content/site*.txt') ?: [] as $file) {
            $this->content[$file] = file_get_contents($file);
        }
    }

    protected function tearDown(): void
    {
        Dir::remove($this->root);

        foreach ($this->content as $file => $content) {
            if ($content !== false) {
                file_put_contents($file, $content);
            }
        }

        parent::tearDown();
    }

    public function testTheBlueprintDeclaresTheAreaForKirbySudo(): void
    {
        $this->boot();

        self::assertTrue($this->area('vault')['sudo']);
        self::assertSame(['mode' => 'area', 'strict' => true], $this->area('ledger')['sudo']);
        self::assertNull($this->area('notes')['sudo']);
        self::assertNull($this->area('journal')['sudo']);
        // Protected fields keep the area open, and a strict field makes it strict.
        self::assertSame(['mode' => 'values', 'strict' => false], $this->area('settings')['sudo']);
        self::assertSame(['mode' => 'values', 'strict' => true], $this->area('bank')['sudo']);
    }

    public function testWithoutKirbySudoNothingIsLocked(): void
    {
        $this->boot();
        $this->kirby->site()->update(['apikey' => 'TEST-api-key']);

        BlueprintAreas::ensureSudo('vault');
        self::assertSame('Vault', $this->kirby->api()->call(self::ROOT . 'vault', 'GET')['title']);
        self::assertSame('TEST-api-key', BlueprintAreas::view('settings')['values']['apikey']);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testTheApiRoutesOfALockedAreaNeedSudoMode(): void
    {
        require dirname(__DIR__) . '/Fixtures/kirby-sudo-double.php';
        Sudo::$modes = ['vault' => 'area'];
        $this->boot();
        $api = $this->kirby->api();

        $routes = [
            ['vault', 'GET'],
            ['vault', 'POST'],
            ['vault/save', 'POST'],
            ['vault/publish', 'POST'],
            ['vault/discard', 'POST'],
            ['vault/sections/note', 'GET'],
            ['vault/fields/note', 'GET'],
        ];

        foreach ($routes as [$path, $method]) {
            Sudo::$ensured = [];

            try {
                $api->call(self::ROOT . $path, $method, ['body' => ['note' => 'TEST-note']]);
                self::fail('A locked session must not reach ' . $method . ' ' . $path . '.');
            } catch (SudoRequiredException $exception) {
                self::assertSame(423, $exception->getHttpCode());
            }

            self::assertSame(['vault'], Sudo::$ensured, $method . ' ' . $path);
        }

        // The list of areas and the change counts hold no values.
        self::assertContains('vault', array_column($api->call('grommasdietz/blueprint-areas/blueprints', 'GET'), 'id'));
        self::assertIsArray($api->call('grommasdietz/blueprint-areas/changes', 'GET')['areas']);

        // An area that needs no sudo mode stays open.
        self::assertSame('Notes', $api->call(self::ROOT . 'notes', 'GET')['title']);

        Sudo::$unlocked = true;
        self::assertSame('Vault', $api->call(self::ROOT . 'vault', 'GET')['title']);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAProtectedFieldSendsNoValueWhileLocked(): void
    {
        require dirname(__DIR__) . '/Fixtures/kirby-sudo-double.php';
        Sudo::$modes = ['settings' => 'values'];
        $this->boot();
        $this->kirby->site()->update(['note' => 'TEST-note', 'apikey' => 'TEST-api-key']);
        // An unsaved change of the field stays hidden too.
        Sudo::$unlocked = true;
        BlueprintAreas::draft('settings', ['apikey' => 'TEST-api-key-draft']);
        Sudo::$unlocked = false;

        $view = BlueprintAreas::view('settings');
        $field = $this->layoutField($view, 'apikey');

        self::assertSame('sudo', $field['type']);
        self::assertSame('API key', $field['label']);
        self::assertFalse($field['strictField']);
        self::assertSame('sudo', $view['fieldProps']['apikey']['type']);
        self::assertArrayNotHasKey('apikey', $view['values']);
        self::assertArrayNotHasKey('apikey', $view['baseline']);
        self::assertSame('TEST-note', $view['values']['note']);
        self::assertStringNotContainsString('TEST-api-key', json_encode($view, JSON_THROW_ON_ERROR));

        // Other fields stay editable, the protected one does not.
        BlueprintAreas::save('settings', ['note' => 'TEST-note-2']);
        self::assertSame('TEST-note-2', $this->kirby->site()->content()->get('note')->value());

        foreach ([
            fn () => BlueprintAreas::save('settings', ['apikey' => 'TEST-attacker']),
            fn () => BlueprintAreas::draft('settings', ['note' => 'TEST-note-3', 'apikey' => 'TEST-attacker']),
            fn () => $this->kirby->api()->call(self::ROOT . 'settings/fields/apikey', 'GET'),
        ] as $request) {
            try {
                $request();
                self::fail('A locked session must not reach the protected field.');
            } catch (SudoRequiredException) {
                $this->addToAssertionCount(1);
            }
        }

        self::assertSame('TEST-api-key', $this->kirby->site()->content()->get('apikey')->value());

        Sudo::$unlocked = true;
        $view = BlueprintAreas::view('settings');

        self::assertSame('text', $view['fieldProps']['apikey']['type']);
        self::assertSame('TEST-api-key-draft', $view['values']['apikey']);
        self::assertSame('TEST-api-key', $view['baseline']['apikey']);
        BlueprintAreas::save('settings', ['apikey' => 'TEST-api-key-2']);
        self::assertSame('TEST-api-key-2', $this->kirby->site()->content()->get('apikey')->value());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAStrictFieldNeedsTheStrictUnlockOfItsArea(): void
    {
        require dirname(__DIR__) . '/Fixtures/kirby-sudo-double.php';
        Sudo::$modes = ['pref-bank' => 'values'];
        Sudo::$strict = ['pref-bank'];
        $this->boot(['panel' => ['areaPrefix' => 'pref-']]);
        $this->kirby->site()->update(['apikey' => 'TEST-api-key', 'iban' => 'TEST-iban']);

        // In sudo mode, the ordinary field opens, the strict one stays locked.
        Sudo::$unlocked = true;
        $view = BlueprintAreas::view('bank');

        self::assertSame('TEST-api-key', $view['values']['apikey']);
        self::assertArrayNotHasKey('iban', $view['values']);
        self::assertTrue($view['fieldProps']['iban']['strictField']);

        Sudo::$ensured = [];

        try {
            BlueprintAreas::save('bank', ['iban' => 'TEST-attacker']);
            self::fail('Sudo mode alone must not change a strict field.');
        } catch (SudoRequiredException) {
            self::assertSame(['pref-bank'], Sudo::$ensured);
        }

        Sudo::$scopes = ['pref-bank'];
        self::assertSame('TEST-iban', BlueprintAreas::view('bank')['values']['iban']);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testTheSiteCanTurnFieldProtectionOff(): void
    {
        require dirname(__DIR__) . '/Fixtures/kirby-sudo-double.php';
        Sudo::$modes = [];
        $this->boot();
        $this->kirby->site()->update(['apikey' => 'TEST-api-key']);

        self::assertSame('TEST-api-key', BlueprintAreas::view('settings')['values']['apikey']);
        BlueprintAreas::save('settings', ['apikey' => 'TEST-api-key-2']);
        self::assertSame([], Sudo::$ensured);
    }

    /** @param array<string, mixed> $options */
    private function boot(array $options = []): void
    {
        $this->bootKirby([
            'options' => [
                'api.allowImpersonation' => true,
                'grommasdietz.blueprint-areas' => ['blueprints.root' => $this->root, ...$options],
            ],
        ])->impersonate('kirby');
    }

    /**
     * @param array<string, mixed> $view
     * @return array<string, mixed>|null
     */
    private function layoutField(array $view, string $name): array|null
    {
        foreach ($view['layout']['tabs'] ?? [] as $tab) {
            foreach ($tab['columns'] ?? [] as $column) {
                if (isset($column['fields'][$name])) {
                    return $column['fields'][$name];
                }
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    private function area(string $id): array
    {
        $definitions = $this->kirby->extensions('areas')[$id] ?? [];
        $definition = is_array($definitions) ? ($definitions[0] ?? null) : $definitions;

        return $definition instanceof \Closure ? $definition($this->kirby) : (array)$definition;
    }
}
