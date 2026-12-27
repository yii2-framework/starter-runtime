<?php

declare(strict_types=1);

namespace yii2\framework\starter\runtime\tests;

use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use yii2\framework\starter\runtime\tests\Provider\LayerProvider;
use yii2\framework\starter\runtime\tests\Support\{FileTree, Json};

use function array_flip;
use function array_intersect_key;
use function array_keys;
use function array_unique;
use function array_values;
use function dirname;
use function escapeshellarg;
use function exec;
use function explode;
use function file_get_contents;
use function implode;
use function is_array;
use function sort;

use const PHP_BINARY;

/**
 * Tests for what `scaffold.json` and `composer.json` of the package declare beyond the files of each layer: the data
 * the installer reads, what the layers contribute to `composer.json`, the files the package distributes, and the syntax
 * of the PHP files the layers ship.
 *
 * {@see LayerProvider} for test case data providers.
 */
final class ManifestTest extends TestCase
{
    public function testComposerJsonDevelopsAgainstThePackagesTheLayersRequire(): void
    {
        $composer = Json::decodeFile(dirname(__DIR__) . '/composer.json');
        $layers = Json::find(Json::decodeFile(dirname(__DIR__) . '/scaffold.json'), 'layers');

        $contributed = [];

        foreach (is_array($layers) ? $layers : [] as $layer) {
            $require = is_array($layer) ? Json::find($layer, 'composer', 'require') : null;

            foreach (is_array($require) ? $require : [] as $package => $constraint) {
                $contributed[$package] = $constraint;
            }
        }

        self::assertNotSame(
            [],
            $contributed,
            'Layers must contribute requirements.',
        );

        // it requires PHP 8.4, and this package is developed and tested on PHP 8.3 too.
        self::assertSame(
            '^0.1.3',
            $contributed['yii2-extensions/rapira'] ?? null,
            "Constraint of 'yii2-extensions/rapira' must match.",
        );
        self::assertNull(
            Json::find($composer, 'require-dev', 'yii2-extensions/rapira'),
            "'yii2-extensions/rapira' must not keep Composer from installing on PHP 8.3.",
        );

        unset($contributed['yii2-extensions/rapira']);

        foreach ($contributed as $package => $constraint) {
            self::assertSame(
                $constraint,
                Json::find($composer, 'require-dev', (string) $package),
                "Development requirement '{$package}' must match the layers.",
            );
        }
    }

    public function testComposerJsonNamesTheManifestAndRequiresOnlyWhatEveryLayerNeeds(): void
    {
        $composer = Json::decodeFile(dirname(__DIR__) . '/composer.json');

        self::assertSame(
            'scaffold.json',
            Json::find($composer, 'extra', 'scaffold', 'manifest'),
            'Manifest path must be named.',
        );
        self::assertSame(
            [
                'php' => '>=8.3',
                'yii2-framework/starter' => '^0.2',
            ],
            Json::find($composer, 'require'),
            'Only PHP and the starter must be required.',
        );
    }

    public function testEveryFileUnderLayersIsCopiedByALayer(): void
    {
        $sources = [];

        foreach (LayerProvider::files() as [, $files]) {
            $sources = [
                ...$sources,
                ...array_values($files),
            ];
        }

        foreach (LayerProvider::extensionLayers() as [, , $source]) {
            $sources[] = $source;
        }

        foreach (LayerProvider::toolLayers() as [, , $files]) {
            $sources = [
                ...$sources,
                ...array_values($files),
            ];
        }

        $shipped = [];

        foreach (FileTree::files(dirname(__DIR__) . '/layers') as $file) {
            $shipped[] = "layers/{$file}";
        }

        // every layer copies the files of `layers/shared`.
        $sources = array_values(array_unique($sources));

        sort($sources);

        self::assertSame(
            $sources,
            $shipped,
            "Files under 'layers/' must be the sources of the layers.",
        );
    }

    #[DataProviderExternal(LayerProvider::class, 'extensionLayers')]
    public function testExtensionLayerAddsOneLineToTheListOfTheImage(string $layer, string $summary, string $source): void
    {
        $manifest = Json::decodeFile(dirname(__DIR__) . '/scaffold.json');

        self::assertSame(
            $summary,
            Json::find($manifest, 'layers', $layer, 'summary'),
            'Summary must match.',
        );
        self::assertSame(
            [
                ['from' => $source, 'to' => 'docker/php/extensions'],
            ],
            Json::find($manifest, 'layers', $layer, 'copy'),
            'Layer must ship only its line of the list.',
        );
        self::assertSame(
            "{$layer}\n",
            file_get_contents(dirname(__DIR__) . "/{$source}"),
            'Line must be the name of the extension, without a version.',
        );
    }

    /**
     * @param array<string, mixed> $membership
     */
    #[DataProviderExternal(LayerProvider::class, 'membership')]
    public function testLayerBelongsToItsGroup(string $layer, array $membership): void
    {
        $declared = Json::find(Json::decodeFile(dirname(__DIR__) . '/scaffold.json'), 'layers', $layer);

        self::assertIsArray(
            $declared,
            "Layer '{$layer}' must be declared.",
        );
        self::assertSame(
            $membership,
            array_intersect_key($declared, array_flip(['group', 'requires-groups', 'recommended'])),
            'Group, required groups and recommendation must match.',
        );
    }

    /**
     * @param list<string> $tools
     */
    #[DataProviderExternal(LayerProvider::class, 'metadata')]
    public function testLayerDeclaresWhatTheInstallerReads(string $layer, string $summary, array $tools): void
    {
        $manifest = Json::decodeFile(dirname(__DIR__) . '/scaffold.json');

        self::assertSame(
            $summary,
            Json::find($manifest, 'layers', $layer, 'summary'),
            'Summary must match.',
        );
        self::assertSame(
            $tools,
            Json::find($manifest, 'layers', $layer, 'requires-tools'),
            'Required tools must match.',
        );
        self::assertSame(
            ['yii2-framework/starter'],
            Json::find($manifest, 'layers', $layer, 'extends'),
            'Layer must extend the starter.',
        );
    }

    public function testManifestAppendsTheGitignoreStubInEveryRuntimeLayer(): void
    {
        $manifest = Json::decodeFile(dirname(__DIR__) . '/scaffold.json');

        self::assertSame(
            LayerProvider::MODES,
            Json::find($manifest, 'modes'),
            "'.gitignore', the list of extensions and the variables of Xdebug must be appended to in every layer.",
        );
        // `text` would keep comments as entries, and `ini` adds the key above the comment and keeps it on removal.
        self::assertSame(
            ['docker/php/extensions' => 'list', 'docker/xdebug.env' => 'list'],
            Json::find($manifest, 'merge'),
            'List of extensions and variables of Xdebug must be merged as lists.',
        );

        foreach (array_keys(LayerProvider::metadata()) as $name) {
            $layer = Json::find($manifest, 'layers', $name);
            $copy = is_array($layer) ? Json::find($layer, 'copy') : null;

            self::assertContains(
                ['from' => 'layers/shared/stubs/gitignore', 'to' => '.gitignore'],
                is_array($copy) ? $copy : [],
                "Layer '{$name}' must copy the stub to '.gitignore'.",
            );
            // an entry of a layer replaces the entry of the manifest for the same destination.
            self::assertNull(
                is_array($layer) ? Json::find($layer, 'modes', '.gitignore') : null,
                "Layer '{$name}' must not name a mode for '.gitignore'.",
            );
        }
    }

    public function testManifestDeclaresTheGroupsTheInstallerOffers(): void
    {
        // `multiple` lets a project take any number of the layers of `extensions`, and one of `runtime`.
        self::assertSame(
            [
                'runtime' => [
                    'summary' => 'The server that runs the application with Docker Compose.',
                ],
                'extensions' => [
                    'multiple' => true,
                    'summary' => 'PHP extensions to build into the image of the runtime.',
                ],
                'debug' => [
                    'summary' => 'Whether Xdebug debugs every request without a trigger.',
                ],
                'ide' => [
                    'summary' => 'The IDE that listens to Xdebug, configured for the project.',
                ],
                'ai' => [
                    'summary' => 'Skills for coding agents, synchronized by Composer.',
                ],
            ],
            Json::find(Json::decodeFile(dirname(__DIR__) . '/scaffold.json'), 'groups'),
            'Groups must be the documented ones.',
        );
    }

    public function testManifestShipsFilesOnlyThroughLayers(): void
    {
        $manifest = Json::decodeFile(dirname(__DIR__) . '/scaffold.json');
        $layers = Json::find($manifest, 'layers');

        // a `copy` of the manifest itself would let a project take the package without selecting a layer.
        self::assertSame(
            ['modes', 'merge', 'groups', 'layers'],
            array_keys($manifest),
            "Manifest must hold only 'modes', 'merge', 'groups' and 'layers'.",
        );
        self::assertSame(
            [
                'angie',
                'apache',
                'franken-php',
                'franken-php-worker',
                'nginx',
                'rapira',
                'rapira-worker',
                'road-runner',
                'memcached',
                'mongodb',
                'soap',
                'yaml',
                'xdebug-request',
                'vscode',
                'phpstorm',
                'skills',
            ],
            is_array($layers) ? array_keys($layers) : null,
            'Layers must be the documented ones.',
        );
    }

    #[DataProviderExternal(LayerProvider::class, 'phpFiles')]
    public function testPhpFileOfALayerHasValidSyntax(string $file): void
    {
        $output = [];
        $exitCode = -1;

        $command = escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg(dirname(__DIR__) . "/{$file}") . ' 2>&1';

        exec($command, $output, $exitCode);

        self::assertSame(
            0,
            $exitCode,
            'Syntax must be valid: ' . implode(' ', $output),
        );
    }

    public function testRuntimeLayersRunTheHostUserScriptAfterEveryInstallAndUpdate(): void
    {
        $layers = Json::find(Json::decodeFile(dirname(__DIR__) . '/scaffold.json'), 'layers');
        $runtime = LayerProvider::metadata();

        foreach (is_array($layers) ? $layers : [] as $name => $layer) {
            // `docker/host-user.php` ships only with a runtime layer, so `skills` alone must not run it.
            self::assertSame(
                isset($runtime[$name])
                    ? [
                        'post-install-cmd' => ['@php docker/host-user.php'],
                        'post-update-cmd' => ['@php docker/host-user.php'],
                    ]
                    : null,
                is_array($layer) ? Json::find($layer, 'composer', 'scripts') : null,
                "Scripts of layer '{$name}' must match.",
            );
        }
    }

    public function testSkillsLayerContributesTheSynchronizerAndIgnoresWhatItWrites(): void
    {
        $manifest = Json::decodeFile(dirname(__DIR__) . '/scaffold.json');
        $skills = Json::decodeFile(dirname(__DIR__) . '/layers/skills/skills.json');

        self::assertSame(
            [
                'require-dev' => [
                    'llm/skills' => '1.15.0',
                    'yii2-extensions/skill' => '^0.1',
                ],
                'config' => [
                    'allow-plugins' => ['llm/skills' => true],
                ],
            ],
            Json::find($manifest, 'layers', 'skills', 'composer'),
            'Contribution must require and allow the plugin.',
        );
        self::assertSame(
            [
                'target' => '.agents/skills',
                'aliases' => ['.claude/skills'],
                'auto-sync' => true,
                'vendor-sources' => false,
                'dependencies' => [
                    'composer' => [
                        'trusted-replace' => true,
                        'trusted' => ['php-forge/*', 'ui-awesome/*', 'yii2-extensions/*', 'yii2-framework/*'],
                    ],
                ],
            ],
            $skills,
            'Configuration of the synchronizer must match.',
        );

        $ignored = explode("\n", (string) file_get_contents(dirname(__DIR__) . '/layers/skills/stubs/gitignore'));

        // the target and the alias are generated output; the alias is a link to an absolute path of the machine.
        self::assertContains(
            '/.agents/skills',
            $ignored,
            'Target must be ignored.',
        );
        self::assertContains(
            '/.claude/skills',
            $ignored,
            'Alias must be ignored.',
        );
    }

    /**
     * @param array<string, string> $files
     * @param array<string, string> $modes
     */
    #[DataProviderExternal(LayerProvider::class, 'toolLayers')]
    public function testToolLayerShipsOnlyItsFiles(string $layer, string $summary, array $files, array $modes): void
    {
        $manifest = Json::decodeFile(dirname(__DIR__) . '/scaffold.json');

        $copy = [];

        foreach ($files as $destination => $source) {
            $copy[] = ['from' => $source, 'to' => $destination];
        }

        self::assertSame(
            $summary,
            Json::find($manifest, 'layers', $layer, 'summary'),
            'Summary must match.',
        );
        self::assertSame(
            $copy,
            Json::find($manifest, 'layers', $layer, 'copy'),
            'Layer must ship only its files.',
        );
        self::assertSame(
            $modes,
            Json::find($manifest, 'layers', $layer, 'modes') ?? [],
            'Modes must match.',
        );
    }
}
