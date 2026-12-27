<?php

declare(strict_types=1);

namespace yii2\framework\starter\runtime\tests;

use HttpSoft\Message\ServerRequestFactory;
use PHPUnit\Framework\Attributes\{DataProviderExternal, TestWith};
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestFactoryInterface;
use yii2\framework\starter\runtime\tests\Provider\LayerProvider;
use yii2\framework\starter\runtime\tests\Support\{Json, PhpProcess, ScaffoldProject};

use function array_keys;
use function dirname;
use function file_get_contents;
use function implode;
use function ksort;
use function sort;
use function str_replace;

/**
 * Tests for the layers of `scaffold.json`, applied to a project built from `yii2-framework/starter` by the
 * `vendor/bin/scaffold` console application of `php-forge/scaffold`: the engine loads and resolves the manifest as it
 * does in a real project.
 *
 * {@see LayerProvider} for test case data providers.
 */
final class LayerTest extends TestCase
{
    /**
     * Scripts every layer contributes, as a project without scripts of its own gets them.
     */
    private const array SCRIPTS = [
        'post-install-cmd' => ['@php docker/host-user.php'],
        'post-update-cmd' => ['@php docker/host-user.php'],
    ];

    #[DataProviderExternal(LayerProvider::class, 'gitignores')]
    public function testAddAppendsTheEnvironmentFileToTheGitignoreOfTheProject(string $before, string $after): void
    {
        $project = ScaffoldProject::create('gitignore');

        $project->write('.gitignore', $before);

        self::assertSame(
            0,
            $project->run('add', ScaffoldProject::PACKAGE, '--layer=franken-php', '--yes')->exitCode,
            'Add must succeed.',
        );
        self::assertSame(
            $after,
            $project->read('.gitignore'),
            'Stub must be appended once, after the lines of the project.',
        );
        self::assertSame(
            [
                'provider' => ScaffoldProject::PACKAGE,
                'mode' => 'append',
                'status' => 'synced',
            ],
            $project->files()['.gitignore'] ?? null,
            "'.gitignore' must be synced in mode 'append'.",
        );
        self::assertSame(
            0,
            $project->run('sync')->exitCode,
            'Sync must succeed.',
        );
        self::assertSame(
            $after,
            $project->read('.gitignore'),
            'Second run must change nothing.',
        );
        self::assertSame(
            0,
            $project->run('status', '--exit-code')->exitCode,
            'Project must have no drift.',
        );
    }

    public function testAddAppendsTheHostUserScriptAfterTheScriptsOfTheProject(): void
    {
        $project = ScaffoldProject::create('scripts-appended');

        $project->write(
            'composer.json',
            <<<JSON
            {
                "name": "app/project",
                "type": "project",
                "extra": {
                    "scaffold": {
                        "allowed-packages": [
                            "yii2-framework/starter"
                        ]
                    }
                },
                "scripts": {
                    "post-install-cmd": [
                        "yii\\\\composer\\\\Installer::postInstall"
                    ],
                    "post-update-cmd": [
                        "yii\\\\composer\\\\Installer::postInstall"
                    ]
                }
            }
            JSON,
        );

        self::assertSame(
            0,
            $project->run('add', ScaffoldProject::PACKAGE, '--layer=apache', '--yes')->exitCode,
            'Add must succeed.',
        );
        self::assertSame(
            [
                'post-install-cmd' => [
                    'yii\composer\Installer::postInstall',
                    '@php docker/host-user.php',
                ],
                'post-update-cmd' => [
                    'yii\composer\Installer::postInstall',
                    '@php docker/host-user.php',
                ],
            ],
            Json::find($project->composerJson(), 'scripts'),
            'Script must follow the ones of the project.',
        );
    }

    #[DataProviderExternal(LayerProvider::class, 'entryScripts')]
    public function testAddKeepsAnEditedEntryScriptUntilItIsReapplied(string $layer, string $entryScript): void
    {
        $project = ScaffoldProject::create("edited-entry-{$layer}");

        $edited = $project->read('public/index.php') . "\n// edited by the project\n";

        $project->write('public/index.php', $edited);

        $result = $project->run('add', ScaffoldProject::PACKAGE, "--layer={$layer}", '--yes');

        self::assertSame(
            0,
            $result->exitCode,
            'Add must succeed.',
        );
        self::assertStringContainsString(
            'User-modified file skipped: "public/index.php".',
            $result->errorOutput,
            'Skipped entry script must be reported.',
        );
        self::assertSame(
            $edited,
            $project->read('public/index.php'),
            'Edited entry script must be kept.',
        );
        self::assertSame(
            [
                'provider' => ScaffoldProject::STARTER,
                'mode' => 'replace',
                'status' => 'conflict',
                'next-provider' => ScaffoldProject::PACKAGE,
            ],
            $project->files()['public/index.php'] ?? null,
            "Entry script must be a 'conflict' the layer takes over.",
        );
        self::assertSame(
            1,
            $project->run('status', '--exit-code')->exitCode,
            'Status must report the conflict.',
        );
        self::assertSame(
            0,
            $project->run('reapply', 'public/index.php', '--force')->exitCode,
            'Reapply must succeed.',
        );
        self::assertSame(
            file_get_contents(dirname(__DIR__) . "/{$entryScript}"),
            $project->read('public/index.php'),
            "Entry script must hold '{$entryScript}'.",
        );
        self::assertSame(
            0,
            $project->run('status', '--exit-code')->exitCode,
            'Project must have no drift left.',
        );
    }

    public function testAddKeepsAScriptTheProjectWritesAsAStringAndSaysSo(): void
    {
        $project = ScaffoldProject::create('scripts-string');

        $project->write(
            'composer.json',
            <<<JSON
            {
                "name": "app/project",
                "type": "project",
                "extra": {
                    "scaffold": {
                        "allowed-packages": [
                            "yii2-framework/starter"
                        ]
                    }
                },
                "scripts": {
                    "post-update-cmd": "@php build.php"
                }
            }
            JSON,
        );

        $result = $project->run('add', ScaffoldProject::PACKAGE, '--layer=nginx', '--yes');

        self::assertSame(
            0,
            $result->exitCode,
            'Add must succeed.',
        );
        self::assertStringContainsString(
            'composer.json keeps its own "scripts.post-update-cmd"; the value "' . ScaffoldProject::PACKAGE
            . '" contributes is not taken.',
            $result->output,
            'Script left out must be reported.',
        );
        self::assertSame(
            [
                'post-update-cmd' => '@php build.php',
                'post-install-cmd' => ['@php docker/host-user.php'],
            ],
            Json::find($project->composerJson(), 'scripts'),
            "String must stay; 'post-install-cmd' must be added.",
        );
    }

    public function testAddRefusesAnExtensionWithoutARuntime(): void
    {
        $project = ScaffoldProject::create('extension-alone');

        $result = $project->run('add', ScaffoldProject::PACKAGE, '--layer=yaml', '--yes');

        self::assertSame(
            1,
            $result->exitCode,
            "Exit code must be '1'.",
        );
        self::assertStringContainsString(
            'The layer "yaml" requires a layer of the group "runtime"; select one of: angie, apache, '
            . 'franken-php, franken-php-worker, nginx, rapira, rapira-worker, road-runner.',
            $result->errorOutput,
            'Error must list the runtime layers.',
        );
    }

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
            'The provider has no layer "tomcat". Available layers: angie, apache, franken-php, franken-php-worker, '
            . 'nginx, rapira, rapira-worker, road-runner, memcached, mongodb, soap, yaml, xdebug-request, vscode, phpstorm, skills.',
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
     * @param array<string, string> $requirements
     */
    #[DataProviderExternal(LayerProvider::class, 'files')]
    public function testAddWritesTheFilesOfTheLayer(string $layer, array $files, array $requirements): void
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
            $mode = LayerProvider::MODES[$destination] ?? 'replace';

            self::assertSame(
                [
                    'provider' => ScaffoldProject::PACKAGE,
                    'mode' => $mode,
                    'status' => 'synced',
                ],
                $written[$destination] ?? null,
                "'{$destination}' must be synced in mode '{$mode}'.",
            );
            // the project has no file of its own there, so an appended stub is copied as it is.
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
        self::assertSame(
            $requirements,
            Json::find($project->composerJson(), 'require') ?? [],
            'Requirements must be the documented ones.',
        );
        self::assertSame(
            self::SCRIPTS,
            Json::find($project->composerJson(), 'scripts'),
            'Scripts must run the host user script after install and update.',
        );
    }

    #[TestWith(['franken-php-worker'], 'franken-php-worker')]
    #[TestWith(['road-runner'], 'road-runner')]
    public function testEntryScriptAnswersARequestWithTheInstalledBridge(string $layer): void
    {
        $project = ScaffoldProject::create("entry-{$layer}");

        self::assertSame(
            0,
            $project->run('add', ScaffoldProject::PACKAGE, "--layer={$layer}", '--yes')->exitCode,
            'Add must succeed.',
        );

        $repository = dirname(__DIR__);

        // loaded after `runtime.php`, as `config/web.php` reads the files in name order.
        $project->write(
            'config/extensions/server.php',
            "<?php\n\nreturn require '{$repository}/tests/Fixture/server/{$layer}.php';\n",
        );
        $project->write('config/params.php', "<?php\n\nreturn ['cookieValidationKey' => 'test'];\n");
        $project->write('resources/views/layouts/main.php', "<?= \$content ?>\n");
        $project->write('resources/views/site/home.php', "Home\n");
        $project->write(
            'vendor/autoload.php',
            "<?php\n\n(require '{$repository}/vendor/autoload.php')->addPsr4('app\\\\', __DIR__ . '/../src');\n"
            . "require '{$repository}/vendor/yiisoft/yii2/Yii.php';\n",
        );

        $result = PhpProcess::run($project->path('.'), $project->path('public/index.php'));

        self::assertSame(
            'status 200',
            $result->errorOutput,
            'Home page must be answered.',
        );
    }

    public function testExtensionLayersStackTheirLinesInOneListThatFollowsTheSelection(): void
    {
        $project = ScaffoldProject::create('extensions');

        // the stub every runtime layer ships holds a comment and no entry.
        $stub = (string) file_get_contents(dirname(__DIR__) . '/layers/shared/project/docker/php/extensions');

        self::assertSame(
            0,
            $project->run('add', ScaffoldProject::PACKAGE, '--layer=nginx', '--layer=yaml', '--layer=soap', '--yes')
                ->exitCode,
            'Add must succeed.',
        );
        // the lines follow the order of the manifest, each after a blank line.
        self::assertSame(
            "{$stub}\nsoap\n\nyaml\n",
            $project->read('docker/php/extensions'),
            'Both lines must follow the stub.',
        );
        self::assertSame(
            ['nginx', 'soap', 'yaml'],
            Json::find($project->composerJson(), 'extra', 'scaffold', 'layer', ScaffoldProject::PACKAGE),
            'Selection must be recorded.',
        );
        self::assertSame(
            0,
            $project->run('remove', ScaffoldProject::PACKAGE, '--layer=yaml', '--yes')->exitCode,
            'Remove must succeed.',
        );
        self::assertSame(
            "{$stub}\nsoap\n",
            $project->read('docker/php/extensions'),
            "Line of 'yaml' must be taken out.",
        );
        self::assertSame(
            0,
            $project->run('add', ScaffoldProject::PACKAGE, '--layer=memcached', '--yes')->exitCode,
            'Add must succeed.',
        );
        self::assertSame(
            "{$stub}\nmemcached\n\nsoap\n",
            $project->read('docker/php/extensions'),
            "Line of 'soap' must stay.",
        );
        self::assertSame(
            0,
            $project->run('status', '--exit-code')->exitCode,
            'Project must have no drift.',
        );
    }

    public function testPhpStormLayerKeepsAnIdeaFileOfTheProject(): void
    {
        $project = ScaffoldProject::create('phpstorm-own');

        // PhpStorm keeps other settings in the file, and scaffold merges no XML.
        $own = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<project version=\"4\">\n"
            . "  <component name=\"PhpIncludePathManager\" />\n</project>\n";

        $project->write('.idea/php.xml', $own);

        self::assertSame(
            0,
            $project->run('add', ScaffoldProject::PACKAGE, '--layer=nginx', '--layer=phpstorm', '--yes')->exitCode,
            'Add must succeed.',
        );
        self::assertSame(
            $own,
            $project->read('.idea/php.xml'),
            'File of the project must stay byte for byte.',
        );
        self::assertSame(
            [
                'provider' => ScaffoldProject::PACKAGE,
                'mode' => 'preserve',
                'status' => 'synced',
            ],
            $project->files()['.idea/php.xml'] ?? null,
            "'.idea/php.xml' must be synced in mode 'preserve'.",
        );
    }

    public function testPruneLeavesAGitignoreWithLinesOfTheProjectToTheProject(): void
    {
        $project = ScaffoldProject::create('gitignore-remove');

        $project->write('.gitignore', "/vendor/\n");

        self::assertSame(
            0,
            $project->run('add', ScaffoldProject::PACKAGE, '--layer=apache', '--yes')->exitCode,
            'Add must succeed.',
        );
        self::assertSame(
            0,
            $project->run('remove', ScaffoldProject::PACKAGE, '--yes')->exitCode,
            'Remove must succeed.',
        );

        $pruned = $project->run('prune', '--force');

        self::assertSame(
            0,
            $pruned->exitCode,
            'Prune must succeed.',
        );
        self::assertStringContainsString(
            'Kept ".gitignore" (merged); it is yours now and no longer tracked.',
            $pruned->output . $pruned->errorOutput,
            'Kept file must be reported.',
        );
        self::assertSame(
            "/vendor/\n\n# environment of Docker Compose on this machine, written by docker/host-user.php\n.env\n",
            $project->read('.gitignore'),
            'Lines of the project and the entry must stay.',
        );
        self::assertSame(
            0,
            $project->run('status', '--exit-code')->exitCode,
            'Project must have no drift left.',
        );
    }

    public function testRemoveKeepsWhatTheProjectEditedAndNamesAChangedConstraint(): void
    {
        $project = ScaffoldProject::create('remove-edited');

        self::assertSame(
            0,
            $project->run('add', ScaffoldProject::PACKAGE, '--layer=franken-php-worker', '--yes')->exitCode,
            'Add must succeed.',
        );

        $composer = $project->composerJson();

        $composer['scripts'] = [
            'post-install-cmd' => ['@php docker/host-user.php'],
            'post-update-cmd' => ['@php docker/host-user.php compose.env'],
        ];
        $composer['require'] = [
            'httpsoft/http-message' => '^1.1',
            'yii2-extensions/franken-php' => '^0.7',
        ];

        $project->write('composer.json', Json::encode($composer));

        $removed = $project->run('remove', ScaffoldProject::PACKAGE, '--yes');

        self::assertSame(
            0,
            $removed->exitCode,
            'Remove must succeed.',
        );
        self::assertSame(
            ['post-update-cmd' => ['@php docker/host-user.php compose.env']],
            Json::find($project->composerJson(), 'scripts'),
            'Edited script item must stay; the untouched one must go with its emptied list.',
        );
        self::assertSame(
            ['yii2-extensions/franken-php' => '^0.7'],
            Json::find($project->composerJson(), 'require'),
            'Changed constraint must stay; the untouched requirement must go.',
        );
        self::assertStringContainsString(
            '[scaffold] composer.json still holds "require.yii2-extensions/franken-php", which "'
            . ScaffoldProject::PACKAGE . '" contributes; review it by hand.',
            $removed->output,
            'Changed constraint must be named.',
        );
        // a list item the project changed is its own: the engine leaves it without a notice.
        self::assertStringNotContainsString(
            'scripts.post-update-cmd',
            $removed->output . $removed->errorOutput,
            'Edited script item must not be named.',
        );
        self::assertStringContainsString(
            '[scaffold] composer.json no longer requires httpsoft/http-message; run "composer update '
            . 'httpsoft/http-message" so Composer uninstalls what nothing else requires.',
            $removed->errorOutput,
            'Closing line must name only the requirement taken back.',
        );
    }

    public function testRemovingALayerLeavesTheScriptsOfTheProjectAsTheyWere(): void
    {
        $project = ScaffoldProject::create('remove-own-scripts');

        $project->write(
            'composer.json',
            <<<JSON
            {
                "name": "app/project",
                "type": "project",
                "extra": {
                    "scaffold": {
                        "allowed-packages": [
                            "yii2-framework/starter"
                        ]
                    }
                },
                "scripts": {
                    "post-install-cmd": [
                        "yii\\\\composer\\\\Installer::postInstall"
                    ],
                    "post-update-cmd": [
                        "yii\\\\composer\\\\Installer::postInstall"
                    ]
                }
            }

            JSON,
        );

        $before = $project->read('composer.json');

        self::assertSame(
            0,
            $project->run('add', ScaffoldProject::PACKAGE, '--layer=apache', '--yes')->exitCode,
            'Add must succeed.',
        );

        $removed = $project->run('remove', ScaffoldProject::PACKAGE, '--yes');

        self::assertSame(
            0,
            $removed->exitCode,
            'Remove must succeed.',
        );
        self::assertSame(
            $before,
            $project->read('composer.json'),
            'composer.json must be the one before add, byte for byte.',
        );
        self::assertStringContainsString(
            '[scaffold] Updated composer.json; run "composer update --lock" so composer.lock matches it.',
            $removed->output,
            'A classic layer must only ask for a lock refresh.',
        );
        self::assertStringNotContainsString(
            'no longer requires',
            $removed->errorOutput,
            'A classic layer must take back no requirement.',
        );
    }

    /**
     * @param array<string, string> $requirements
     * @param list<string> $orphans
     */
    #[DataProviderExternal(LayerProvider::class, 'workerLayers')]
    public function testRemovingAWorkerLayerRestoresTheEntryScriptAndComposerJson(
        string $layer,
        array $requirements,
        array $orphans,
    ): void {
        $project = ScaffoldProject::create("remove-{$layer}");

        $before = $project->read('composer.json');
        $added = $project->run('add', ScaffoldProject::PACKAGE, "--layer={$layer}", '--yes');

        self::assertSame(
            0,
            $added->exitCode,
            'Add must succeed.',
        );
        self::assertStringContainsString(
            'composer.json requires new packages (' . implode(', ', array_keys($requirements))
            . '); run "composer update" to install them.',
            $added->errorOutput,
            'Add must ask for a Composer update.',
        );

        $removed = $project->run('remove', ScaffoldProject::PACKAGE, '--yes');

        self::assertSame(
            0,
            $removed->exitCode,
            'Remove must succeed.',
        );

        $packages = array_keys($requirements);

        // `add` recorded what it wrote and the project left it as it was, so all of it goes back.
        self::assertSame(
            $before,
            $project->read('composer.json'),
            'composer.json must be the one before add, byte for byte.',
        );
        self::assertStringNotContainsString(
            'review it by hand',
            $removed->output,
            'No contribution may be left for review.',
        );
        self::assertStringContainsString(
            '[scaffold] Updated composer.json.',
            $removed->output,
            'Write must be reported without the lock advice.',
        );
        self::assertStringContainsString(
            '[scaffold] composer.json no longer requires ' . implode(', ', $packages) . '; run "composer update '
            . implode(' ', $packages) . '" so Composer uninstalls what nothing else requires.',
            $removed->errorOutput,
            'Closing line must name the update to run.',
        );
        self::assertSame(
            ScaffoldProject::starterFile('public/index.php'),
            $project->read('public/index.php'),
            'Entry script must be the one of the starter again.',
        );
        self::assertSame(
            ScaffoldProject::STARTER,
            Json::find($project->files(), 'public/index.php', 'provider'),
            'Starter must own the entry script again.',
        );

        $found = array_keys($project->filesWhere('status', 'orphan'));

        sort($found);

        self::assertSame(
            $orphans,
            $found,
            'Orphans must be the other files of the layer.',
        );
        self::assertSame(
            0,
            $project->run('prune', '--force')->exitCode,
            'Prune must succeed.',
        );
        self::assertSame(
            0,
            $project->run('status', '--exit-code')->exitCode,
            'Project must have no drift left.',
        );
    }

    public function testRemovingTheDebugLayerTakesItsLineOutAndKeepsTheFile(): void
    {
        $project = ScaffoldProject::create('xdebug-request');

        // the stub every runtime layer ships holds a comment and no entry.
        $stub = (string) file_get_contents(dirname(__DIR__) . '/layers/shared/project/docker/xdebug.env');

        self::assertSame(
            0,
            $project->run('add', ScaffoldProject::PACKAGE, '--layer=apache', '--layer=xdebug-request', '--yes')
                ->exitCode,
            'Add must succeed.',
        );
        self::assertSame(
            "{$stub}\nPHP_XDEBUG_START_WITH_REQUEST=yes\n",
            $project->read('docker/xdebug.env'),
            'Line of the layer must follow the stub.',
        );
        self::assertSame(
            0,
            $project->run('remove', ScaffoldProject::PACKAGE, '--layer=xdebug-request', '--yes')->exitCode,
            'Remove must succeed.',
        );
        // `compose.yaml` reads the file while it exists, so the line goes with `remove`, without `prune`.
        self::assertSame(
            $stub,
            $project->read('docker/xdebug.env'),
            'Only the stub must stay.',
        );
        self::assertSame(
            0,
            $project->run('status', '--exit-code')->exitCode,
            'Project must have no drift and no orphan.',
        );
    }

    public function testRemovingTheSkillsLayerKeepsTheRuntimeLayer(): void
    {
        $project = ScaffoldProject::create('skills-remove');

        self::assertSame(
            0,
            $project->run('add', ScaffoldProject::PACKAGE, '--layer=nginx', '--layer=skills', '--yes')->exitCode,
            'Add must succeed.',
        );

        $removed = $project->run('remove', ScaffoldProject::PACKAGE, '--layer=skills', '--yes');

        self::assertSame(
            0,
            $removed->exitCode,
            'Remove must succeed.',
        );
        self::assertStringContainsString(
            '[scaffold] composer.json no longer requires llm/skills, yii2-extensions/skill; run "composer update '
            . 'llm/skills yii2-extensions/skill" so Composer uninstalls what nothing else requires.',
            $removed->errorOutput,
            'Closing line must name the update to run.',
        );

        $composer = $project->composerJson();

        self::assertNull(
            Json::find($composer, 'require-dev'),
            "'require-dev' the layer created must go.",
        );
        self::assertNull(
            Json::find($composer, 'config'),
            "'config' the layer created must go.",
        );
        self::assertSame(
            self::SCRIPTS,
            Json::find($composer, 'scripts'),
            'Scripts of the runtime layer must stay.',
        );
        self::assertSame(
            "# environment of Docker Compose on this machine, written by docker/host-user.php\n.env\n",
            $project->read('.gitignore'),
            'Only the entry of the runtime layer must stay.',
        );
        self::assertSame(
            ['skills.json'],
            array_keys($project->filesWhere('status', 'orphan')),
            "Orphan must be 'skills.json' only.",
        );
        self::assertSame(
            0,
            $project->run('prune', '--force')->exitCode,
            'Prune must succeed.',
        );
        self::assertSame(
            0,
            $project->run('status', '--exit-code')->exitCode,
            'Project must have no drift left.',
        );
    }

    /**
     * @param list<string> $layers
     * @param array<string, list<string>>|null $scripts
     */
    #[DataProviderExternal(LayerProvider::class, 'skillsSelections')]
    public function testSkillsLayerAppliesWithOrWithoutARuntimeLayer(
        array $layers,
        string $gitignore,
        array|null $scripts,
    ): void {
        $project = ScaffoldProject::create('skills-' . implode('-', $layers));

        $arguments = ['add', ScaffoldProject::PACKAGE];

        foreach ($layers as $layer) {
            $arguments[] = "--layer={$layer}";
        }

        $result = $project->run(...[...$arguments, '--yes']);

        self::assertSame(
            0,
            $result->exitCode,
            'Add must succeed.',
        );
        self::assertStringContainsString(
            'composer.json requires new packages (llm/skills, yii2-extensions/skill); run "composer update" to install '
            . 'them.',
            $result->errorOutput,
            'Add must ask for a Composer update.',
        );
        self::assertSame(
            file_get_contents(dirname(__DIR__) . '/layers/skills/skills.json'),
            $project->read('skills.json'),
            "'skills.json' must hold 'layers/skills/skills.json'.",
        );
        self::assertSame(
            [
                'provider' => ScaffoldProject::PACKAGE,
                'mode' => 'preserve',
                'status' => 'synced',
            ],
            $project->files()['skills.json'] ?? null,
            "'skills.json' must be synced in mode 'preserve'.",
        );
        self::assertSame(
            $gitignore,
            $project->read('.gitignore'),
            'Entries of the selected layers must follow one another.',
        );

        $composer = $project->composerJson();

        self::assertSame(
            [
                'llm/skills' => '1.15.0',
                'yii2-extensions/skill' => '^0.1',
            ],
            Json::find($composer, 'require-dev'),
            'Development requirements must be the documented ones.',
        );
        self::assertSame(
            ['llm/skills' => true],
            Json::find($composer, 'config', 'allow-plugins'),
            'Plugin must be allowed.',
        );
        self::assertSame(
            $scripts,
            Json::find($composer, 'scripts'),
            'Host user script must come only with a runtime layer.',
        );
        self::assertSame(
            0,
            $project->run('status', '--exit-code')->exitCode,
            'Project must have no drift.',
        );
    }

    public function testSkillsLayerKeepsTheTrustedPackagesTheProjectAdds(): void
    {
        $project = ScaffoldProject::create('skills-edited');

        self::assertSame(
            0,
            $project->run('add', ScaffoldProject::PACKAGE, '--layer=skills', '--yes')->exitCode,
            'Add must succeed.',
        );

        $edited = str_replace('"yii2-framework/*"', '"yii2-framework/*", "acme/*"', $project->read('skills.json'));

        $project->write('skills.json', $edited);

        self::assertSame(
            0,
            $project->run('sync')->exitCode,
            'Sync must succeed.',
        );
        self::assertSame(
            $edited,
            $project->read('skills.json'),
            'Edited file must stay byte for byte.',
        );
        self::assertSame(
            'modified',
            Json::find($project->files(), 'skills.json', 'status'),
            "Edited file must be reported as 'modified'.",
        );
        // a `preserve` file is seeded once for the project to edit, so an edit is no drift.
        self::assertSame(
            0,
            $project->run('status', '--exit-code')->exitCode,
            'Edit must not count as drift.',
        );
    }

    #[TestWith(['franken-php-worker'], 'franken-php-worker')]
    #[TestWith(['rapira-worker'], 'rapira-worker')]
    #[TestWith(['road-runner'], 'road-runner')]
    public function testStarterConfigurationGainsTheContainerDefinitionsOfAWorkerLayer(string $layer): void
    {
        $project = ScaffoldProject::create("container-{$layer}");

        self::assertSame(
            0,
            $project->run('add', ScaffoldProject::PACKAGE, "--layer={$layer}", '--yes')->exitCode,
            'Add must succeed.',
        );

        $config = $project->webConfiguration();

        self::assertSame(
            ServerRequestFactory::class,
            Json::find($config, 'container', 'definitions', ServerRequestFactoryInterface::class),
            'PSR-17 factories must be bound.',
        );
        self::assertNotNull(
            Json::find($config, 'container', 'definitions', 'app\usecases\shared\view\ViewRendererInterface'),
            'Definitions of the starter must stay.',
        );
    }

    /**
     * @param list<string> $takenBack
     * @param array<string, string> $requirements
     */
    #[DataProviderExternal(LayerProvider::class, 'workerSwitches')]
    public function testSwitchingBetweenWorkerLayersRequiresOnlyTheNewRuntime(
        string $from,
        string $to,
        array $takenBack,
        array $requirements,
    ): void {
        $project = ScaffoldProject::create("worker-switch-{$from}-{$to}");

        self::assertSame(
            0,
            $project->run('add', ScaffoldProject::PACKAGE, "--layer={$from}", '--yes')->exitCode,
            "Adding '{$from}' must succeed.",
        );

        $removed = $project->run('remove', ScaffoldProject::PACKAGE, '--yes');

        // the shared `httpsoft/http-message` goes with the old layer and comes back with the new one.
        self::assertStringContainsString(
            '[scaffold] composer.json no longer requires ' . implode(', ', $takenBack) . '; run "composer update '
            . implode(' ', $takenBack) . '" so Composer uninstalls what nothing else requires.',
            $removed->errorOutput,
            'Remove must take back every requirement of the old layer.',
        );

        $added = $project->run('add', ScaffoldProject::PACKAGE, "--layer={$to}", '--yes');

        self::assertSame(
            0,
            $added->exitCode,
            "Adding '{$to}' must succeed.",
        );
        self::assertStringContainsString(
            'composer.json requires new packages (' . implode(', ', array_keys($requirements))
            . '); run "composer update" to install them.',
            $added->errorOutput,
            'Add must require the packages of the new layer.',
        );
        self::assertSame(
            $requirements,
            Json::find($project->composerJson(), 'require'),
            'Requirements must be those of the new layer only.',
        );
        self::assertSame(
            self::SCRIPTS,
            Json::find($project->composerJson(), 'scripts'),
            'Each script must be listed once.',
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

        if (!isset($files['public/index.php'])) {
            self::assertSame(
                ScaffoldProject::starterFile('public/index.php'),
                $project->read('public/index.php'),
                "Entry script must be the one of the starter when '{$to}' ships none.",
            );
        }

        self::assertSame(
            self::SCRIPTS,
            Json::find($project->composerJson(), 'scripts'),
            'Scripts must be listed once after the switch.',
        );
        self::assertSame(
            LayerProvider::requirementsOf($to),
            Json::find($project->composerJson(), 'require') ?? [],
            "Requirements must be those of '{$to}' only.",
        );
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
            'The provider ships its files through layers; select one of: angie, apache, franken-php, '
            . 'franken-php-worker, nginx, rapira, rapira-worker, road-runner, memcached, mongodb, soap, yaml, '
            . 'xdebug-request, vscode, phpstorm, skills.',
            $result->errorOutput,
            'Error must list the layers.',
        );
    }

    public function testVscodeLayerAddsItsConfigurationToALaunchFileOfTheProject(): void
    {
        $project = ScaffoldProject::create('vscode-own');

        $project->write(
            '.vscode/launch.json',
            "{\n  \"version\": \"0.2.0\",\n  \"configurations\": [\n    {\n      \"name\": \"Mine\",\n"
            . "      \"type\": \"node\",\n      \"request\": \"launch\"\n    }\n  ]\n}\n",
        );

        self::assertSame(
            0,
            $project->run('add', ScaffoldProject::PACKAGE, '--layer=nginx', '--layer=vscode', '--yes')->exitCode,
            'Add must succeed.',
        );
        self::assertSame(
            [
                'version' => '0.2.0',
                'configurations' => [
                    [
                        'name' => 'Mine',
                        'type' => 'node',
                        'request' => 'launch',
                    ],
                    [
                        'name' => 'Listen for Xdebug',
                        'type' => 'php',
                        'request' => 'launch',
                        'port' => 9003,
                        'pathMappings' => ['/app' => '${workspaceFolder}'],
                    ],
                ],
            ],
            Json::decode($project->read('.vscode/launch.json')),
            'Configuration of the layer must follow the one of the project.',
        );
        self::assertSame(
            0,
            $project->run('status', '--exit-code')->exitCode,
            'Project must have no drift.',
        );
    }
}
