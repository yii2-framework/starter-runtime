<?php

declare(strict_types=1);

namespace yii2\framework\starter\runtime\tests;

use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use yii2\framework\starter\runtime\tests\Provider\LayerProvider;
use yii2\framework\starter\runtime\tests\Support\{Json, ScaffoldProject};

use function array_keys;
use function dirname;
use function file_get_contents;
use function ksort;
use function sort;

/**
 * Tests for the layers of `scaffold.json`, applied to a project built from `yii2-framework/starter` by the
 * `vendor/bin/scaffold` console application of `php-forge/scaffold`: the engine loads and resolves the manifest as it
 * does in a real project.
 *
 * {@see LayerProvider} for test case data providers.
 */
final class LayerTest extends TestCase
{
    public function testAddRejectsAnUnknownLayer(): void
    {
        $project = ScaffoldProject::create('unknown-layer');

        $composerJson = $project->read('composer.json');
        $result = $project->run('add', ScaffoldProject::PACKAGE, '--layer=tomcat', '--yes');

        self::assertSame(
            1,
            $result->exitCode,
            "Exit code must be '1'.",
        );
        self::assertStringContainsString(
            'The provider has no layer "tomcat". Available layers: apache, franken-php, nginx.',
            $result->errorOutput,
            'Error must list the layers.',
        );
        self::assertSame(
            $composerJson,
            $project->read('composer.json'),
            'composer.json must be left as it was.',
        );
    }

    /**
     * @param array<string, string> $files
     */
    #[DataProviderExternal(LayerProvider::class, 'files')]
    public function testAddWritesTheFilesOfTheLayer(string $layer, array $files): void
    {
        $project = ScaffoldProject::create("add-{$layer}");

        $result = $project->run('add', ScaffoldProject::PACKAGE, "--layer={$layer}", '--yes');

        self::assertSame(
            0,
            $result->exitCode,
            'Add must succeed.',
        );

        $written = $project->filesWhere('provider', ScaffoldProject::PACKAGE);

        ksort($files);
        ksort($written);

        self::assertSame(
            array_keys($files),
            array_keys($written),
            'Destinations must be the documented ones.',
        );

        foreach ($files as $destination => $source) {
            self::assertSame(
                [
                    'provider' => ScaffoldProject::PACKAGE,
                    'mode' => 'replace',
                    'status' => 'synced',
                ],
                $written[$destination] ?? null,
                "'{$destination}' must be synced in mode 'replace'.",
            );
            self::assertSame(
                file_get_contents(dirname(__DIR__) . "/{$source}"),
                $project->read($destination),
                "'{$destination}' must hold '{$source}'.",
            );
        }

        self::assertSame(
            0,
            $project->run('status', '--exit-code')->exitCode,
            'Every file of the starter must stay synced.',
        );
        self::assertSame(
            [
                'allowed-packages' => [
                    ScaffoldProject::STARTER,
                    ScaffoldProject::PACKAGE,
                ],
                'layer' => [
                    ScaffoldProject::PACKAGE => $layer,
                ],
            ],
            Json::find($project->composerJson(), 'extra', 'scaffold'),
            'Selection must be recorded.',
        );
        self::assertArrayNotHasKey(
            'require',
            $project->composerJson(),
            'Layer must contribute no requirement.',
        );
    }

    /**
     * @param list<string> $orphans
     * @param array<string, string> $files
     */
    #[DataProviderExternal(LayerProvider::class, 'switches')]
    public function testSwitchingLayersLeavesOrphansThatPruneDeletes(
        string $from,
        string $to,
        array $orphans,
        array $files,
    ): void {
        $project = ScaffoldProject::create("switch-{$from}-{$to}");

        self::assertSame(
            0,
            $project->run('add', ScaffoldProject::PACKAGE, "--layer={$from}", '--yes')->exitCode,
            "Adding '{$from}' must succeed.",
        );
        self::assertSame(
            0,
            $project->run('remove', ScaffoldProject::PACKAGE, '--yes')->exitCode,
            "Removing '{$from}' must succeed.",
        );
        self::assertSame(
            0,
            $project->run('add', ScaffoldProject::PACKAGE, "--layer={$to}", '--yes')->exitCode,
            "Adding '{$to}' must succeed.",
        );

        $found = array_keys($project->filesWhere('status', 'orphan'));

        sort($found);

        self::assertSame(
            $orphans,
            $found,
            "Orphans must be the files only '{$from}' ships.",
        );
        self::assertSame(
            0,
            $project->run('prune', '--force')->exitCode,
            'Prune must succeed.',
        );

        foreach ($orphans as $orphan) {
            self::assertFileDoesNotExist(
                $project->path($orphan),
                "'{$orphan}' must be deleted.",
            );
        }

        self::assertSame(
            0,
            $project->run('status', '--exit-code')->exitCode,
            'Project must have no drift left.',
        );

        foreach ($files as $destination => $source) {
            self::assertSame(
                file_get_contents(dirname(__DIR__) . "/{$source}"),
                $project->read($destination),
                "'{$destination}' must hold '{$source}'.",
            );
        }
    }

    public function testSyncStopsWhenNoLayerIsSelected(): void
    {
        $project = ScaffoldProject::create('no-layer');

        $project->write(
            'composer.json',
            <<<JSON
            {
                "name": "app/project",
                "type": "project",
                "extra": {
                    "scaffold": {
                        "allowed-packages": [
                            "yii2-framework/starter",
                            "yii2-framework/starter-runtime"
                        ]
                    }
                }
            }
            JSON,
        );

        $result = $project->run('sync');

        self::assertSame(
            1,
            $result->exitCode,
            "Exit code must be '1'.",
        );
        self::assertStringContainsString(
            'The provider ships its files through layers; select one of: apache, franken-php, nginx.',
            $result->errorOutput,
            'Error must list the layers.',
        );
    }
}
