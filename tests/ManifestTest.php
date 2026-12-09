<?php

declare(strict_types=1);

namespace yii2\framework\starter\runtime\tests;

use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use yii2\framework\starter\runtime\tests\Provider\LayerProvider;
use yii2\framework\starter\runtime\tests\Support\{FileTree, Json};

use function array_keys;
use function array_merge;
use function array_values;
use function dirname;
use function is_array;
use function sort;

/**
 * Tests for what `scaffold.json` and `composer.json` of the package declare beyond the files of each layer: the data
 * the installer reads, and the files the package distributes.
 *
 * {@see LayerProvider} for test case data providers.
 */
final class ManifestTest extends TestCase
{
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
                'yii2-framework/starter' => '^0.1@dev',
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

        $shipped = [];

        foreach (FileTree::files(dirname(__DIR__) . '/layers') as $file) {
            $shipped[] = "layers/{$file}";
        }

        sort($sources);

        self::assertSame(
            $sources,
            $shipped,
            "Files under 'layers/' must be the sources of the layers.",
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

    public function testManifestShipsFilesOnlyThroughLayers(): void
    {
        $manifest = Json::decodeFile(dirname(__DIR__) . '/scaffold.json');
        $layers = Json::find($manifest, 'layers');

        self::assertSame(
            ['layers'],
            array_keys($manifest),
            "Manifest must hold only 'layers'.",
        );
        self::assertSame(
            ['apache', 'franken-php', 'nginx'],
            is_array($layers) ? array_keys($layers) : null,
            'Layers must be the documented ones.',
        );
    }
}
