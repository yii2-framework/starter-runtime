<?php

declare(strict_types=1);

namespace yii2\framework\starter\runtime\tests\Provider;

use yii2\framework\starter\runtime\tests\{LayerTest, ManifestTest};
use yii2\framework\starter\runtime\tests\Support\FileTree;

use function array_keys;
use function dirname;
use function str_ends_with;

/**
 * Data provider for {@see LayerTest} and {@see ManifestTest} test cases.
 */
final class LayerProvider
{
    /**
     * Destinations every layer writes in a mode other than `replace`.
     */
    public const array MODES = [
        '.gitignore' => 'append',
        'docker/php/extensions' => 'append',
        'docker/xdebug.env' => 'append',
    ];

    /**
     * @return array<string, array{string, string}>
     */
    public static function entryScripts(): array
    {
        return [
            'franken-php-worker' => [
                'franken-php-worker',
                'layers/franken-php-worker/public/index.php',
            ],
            'rapira-worker' => [
                'rapira-worker',
                'layers/rapira-worker/public/index.php',
            ],
            'road-runner' => [
                'road-runner',
                'layers/road-runner/public/index.php',
            ],
        ];
    }

    /**
     * Returns each extension layer with its summary and the one line it adds to `docker/php/extensions`.
     *
     * @return array<string, array{string, string, string}>
     */
    public static function extensionLayers(): array
    {
        return [
            'memcached' => [
                'memcached',
                'The memcached extension, a client of Memcached, built into the image.',
                'layers/memcached/docker/php/extensions',
            ],
            'mongodb' => [
                'mongodb',
                'The mongodb extension, the driver of MongoDB, built into the image.',
                'layers/mongodb/docker/php/extensions',
            ],
            'soap' => [
                'soap',
                'The soap extension, for SOAP clients and servers, built into the image.',
                'layers/soap/docker/php/extensions',
            ],
            'yaml' => [
                'yaml',
                'The yaml extension, to parse and write YAML, built into the image.',
                'layers/yaml/docker/php/extensions',
            ],
        ];
    }

    /**
     * @return array<string, array{string, array<string, string>, array<string, string>}>
     */
    public static function files(): array
    {
        $files = self::layerFiles();
        $requirements = self::requirements();

        return [
            'angie' => [
                'angie',
                $files['angie'],
                [],
            ],
            'apache' => [
                'apache',
                $files['apache'],
                [],
            ],
            'franken-php' => [
                'franken-php',
                $files['franken-php'],
                [],
            ],
            'franken-php-worker' => [
                'franken-php-worker',
                $files['franken-php-worker'],
                $requirements['franken-php-worker'],
            ],
            'nginx' => [
                'nginx',
                $files['nginx'],
                [],
            ],
            'rapira' => [
                'rapira',
                $files['rapira'],
                [],
            ],
            'rapira-worker' => [
                'rapira-worker',
                $files['rapira-worker'],
                $requirements['rapira-worker'],
            ],
            'road-runner' => [
                'road-runner',
                $files['road-runner'],
                $requirements['road-runner'],
            ],
        ];
    }

    /**
     * Returns `.gitignore` files of a project before and after a layer appends its stub.
     *
     * @return array<string, array{string, string}>
     */
    public static function gitignores(): array
    {
        // the `.gitignore` the installer writes into a new project.
        $installer = "# composer\n/vendor/\n\n# runtime\n/runtime/*\n!/runtime/.gitignore\n\n"
            . "# published assets\n/public/assets/*\n!/public/assets/.gitignore\n";

        return [
            'entry already listed' => [
                "/vendor/\n.env\n",
                "/vendor/\n.env\n",
            ],
            'file of the installer' => [
                $installer,
                $installer
                . "\n# environment of Docker Compose on this machine, written by docker/host-user.php\n.env\n",
            ],
        ];
    }

    /**
     * Returns each layer with its `group`, `requires-groups` and `recommended` as the manifest declares them.
     *
     * @return array<string, array{string, array<string, mixed>}>
     */
    public static function membership(): array
    {
        $membership = [];

        foreach (array_keys(self::metadata()) as $layer) {
            $membership[$layer] = [
                $layer,
                $layer === 'nginx' ? ['group' => 'runtime', 'recommended' => true] : ['group' => 'runtime'],
            ];
        }

        foreach (array_keys(self::extensionLayers()) as $layer) {
            $membership[$layer] = [
                $layer,
                ['group' => 'extensions', 'requires-groups' => ['runtime']],
            ];
        }

        $membership['xdebug-request'] = [
            'xdebug-request',
            ['group' => 'debug', 'requires-groups' => ['runtime']],
        ];
        $membership['vscode'] = [
            'vscode',
            ['group' => 'ide', 'requires-groups' => ['runtime']],
        ];
        $membership['phpstorm'] = [
            'phpstorm',
            ['group' => 'ide', 'requires-groups' => ['runtime']],
        ];
        $membership['skills'] = [
            'skills',
            ['group' => 'ai', 'recommended' => true],
        ];

        return $membership;
    }

    /**
     * @return array<string, array{string, string, list<string>}>
     */
    public static function metadata(): array
    {
        return [
            'angie' => [
                'angie',
                'Angie with PHP-FPM, run with Docker Compose.',
                ['docker'],
            ],
            'apache' => [
                'apache',
                'Apache with PHP-FPM, run with Docker Compose.',
                ['docker'],
            ],
            'franken-php' => [
                'franken-php',
                'FrankenPHP in classic mode, run with Docker Compose.',
                ['docker'],
            ],
            'franken-php-worker' => [
                'franken-php-worker',
                'FrankenPHP in worker mode, run with Docker Compose.',
                ['docker'],
            ],
            'nginx' => [
                'nginx',
                'nginx with PHP-FPM, run with Docker Compose.',
                ['docker'],
            ],
            'rapira' => [
                'rapira',
                'Rapira in classic mode, run with Docker Compose.',
                ['docker'],
            ],
            'rapira-worker' => [
                'rapira-worker',
                'Rapira in worker mode, run with Docker Compose.',
                ['docker'],
            ],
            'road-runner' => [
                'road-runner',
                'RoadRunner, run with Docker Compose.',
                ['docker'],
            ],
        ];
    }

    /**
     * Returns every PHP file under `layers/`, relative to the repository root.
     *
     * @return array<string, array{string}>
     */
    public static function phpFiles(): array
    {
        $files = [];

        foreach (FileTree::files(dirname(__DIR__, 2) . '/layers') as $file) {
            if (str_ends_with($file, '.php')) {
                $files[$file] = ["layers/{$file}"];
            }
        }

        return $files;
    }

    /**
     * Returns the requirements a layer contributes to `composer.json`, none for a classic layer.
     *
     * @return array<string, string>
     */
    public static function requirementsOf(string $layer): array
    {
        return self::requirements()[$layer] ?? [];
    }

    /**
     * Returns selections that take the `skills` layer, alone and with a runtime layer, with the `.gitignore` and the
     * scripts the project gets.
     *
     * @return array<string, array{list<string>, string, array<string, list<string>>|null}>
     */
    public static function skillsSelections(): array
    {
        $skills = "# agent skills, synchronized by llm/skills on every Composer install and update\n/.agents/skills\n"
            . "/.claude/skills\n";

        return [
            'alone' => [
                ['skills'],
                $skills,
                null,
            ],
            'with nginx' => [
                ['nginx', 'skills'],
                "# environment of Docker Compose on this machine, written by docker/host-user.php\n.env\n\n{$skills}",
                [
                    'post-install-cmd' => ['@php docker/host-user.php'],
                    'post-update-cmd' => ['@php docker/host-user.php'],
                ],
            ],
        ];
    }

    /**
     * @return array<string, array{string, string, list<string>, array<string, string>}>
     */
    public static function switches(): array
    {
        $files = self::layerFiles();

        $angie = ['docker/angie/default.conf'];
        $apache = ['public/.htaccess'];
        $frankenPhp = ['Caddyfile'];
        $nginx = ['docker/nginx/default.conf'];

        return [
            'angie to nginx' => [
                'angie',
                'nginx',
                $angie,
                $files['nginx'],
            ],
            'angie to road-runner' => [
                'angie',
                'road-runner',
                $angie,
                $files['road-runner'],
            ],
            'apache to angie' => [
                'apache',
                'angie',
                $apache,
                $files['angie'],
            ],
            'apache to franken-php' => [
                'apache',
                'franken-php',
                $apache,
                $files['franken-php'],
            ],
            'apache to franken-php-worker' => [
                'apache',
                'franken-php-worker',
                $apache,
                $files['franken-php-worker'],
            ],
            'apache to nginx' => [
                'apache',
                'nginx',
                $apache,
                $files['nginx'],
            ],
            'franken-php to apache' => [
                'franken-php',
                'apache',
                $frankenPhp,
                $files['apache'],
            ],
            'franken-php to franken-php-worker' => [
                'franken-php',
                'franken-php-worker',
                [],
                $files['franken-php-worker'],
            ],
            'franken-php to nginx' => [
                'franken-php',
                'nginx',
                $frankenPhp,
                $files['nginx'],
            ],
            'franken-php-worker to franken-php' => [
                'franken-php-worker',
                'franken-php',
                ['config/extensions/runtime.php'],
                $files['franken-php'],
            ],
            'franken-php-worker to rapira-worker' => [
                'franken-php-worker',
                'rapira-worker',
                $frankenPhp,
                $files['rapira-worker'],
            ],
            'franken-php-worker to road-runner' => [
                'franken-php-worker',
                'road-runner',
                $frankenPhp,
                $files['road-runner'],
            ],
            'nginx to angie' => [
                'nginx',
                'angie',
                $nginx,
                $files['angie'],
            ],
            'nginx to apache' => [
                'nginx',
                'apache',
                $nginx,
                $files['apache'],
            ],
            'nginx to franken-php' => [
                'nginx',
                'franken-php',
                $nginx,
                $files['franken-php'],
            ],
            'nginx to rapira' => [
                'nginx',
                'rapira',
                $nginx,
                $files['rapira'],
            ],
            'nginx to road-runner' => [
                'nginx',
                'road-runner',
                $nginx,
                $files['road-runner'],
            ],
            'rapira to rapira-worker' => [
                'rapira',
                'rapira-worker',
                [],
                $files['rapira-worker'],
            ],
            'rapira-worker to rapira' => [
                'rapira-worker',
                'rapira',
                ['config/extensions/runtime.php'],
                $files['rapira'],
            ],
            'road-runner to franken-php-worker' => [
                'road-runner',
                'franken-php-worker',
                ['.rr.yaml'],
                $files['franken-php-worker'],
            ],
            'road-runner to nginx' => [
                'road-runner',
                'nginx',
                [
                    '.rr.yaml',
                    'config/extensions/runtime.php',
                ],
                $files['nginx'],
            ],
        ];
    }

    /**
     * Returns each layer of the groups `debug`, `ide` and `ai` with its summary, its files keyed by destination, and
     * the modes it names.
     *
     * @return array<string, array{string, string, array<string, string>, array<string, string>}>
     */
    public static function toolLayers(): array
    {
        return [
            'phpstorm' => [
                'phpstorm',
                'PhpStorm, with the server app mapped to /app in a new project.',
                ['.idea/php.xml' => 'layers/phpstorm/php.xml'],
                ['.idea/php.xml' => 'preserve'],
            ],
            'skills' => [
                'skills',
                'Agent skills of Yii and of the installed packages.',
                [
                    'skills.json' => 'layers/skills/skills.json',
                    '.gitignore' => 'layers/skills/stubs/gitignore',
                ],
                ['skills.json' => 'preserve'],
            ],
            'vscode' => [
                'vscode',
                'Visual Studio Code, set to listen to Xdebug.',
                [
                    '.vscode/launch.json' => 'layers/vscode/launch.json',
                    '.vscode/extensions.json' => 'layers/vscode/extensions.json',
                ],
                [
                    '.vscode/extensions.json' => 'append',
                    '.vscode/launch.json' => 'append',
                ],
            ],
            'xdebug-request' => [
                'xdebug-request',
                'Xdebug connects to the IDE at every request, without a trigger.',
                ['docker/xdebug.env' => 'layers/xdebug-request/docker/xdebug.env'],
                [],
            ],
        ];
    }

    /**
     * @return array<string, array{string, array<string, string>, list<string>}>
     */
    public static function workerLayers(): array
    {
        $requirements = self::requirements();

        return [
            'franken-php-worker' => [
                'franken-php-worker',
                $requirements['franken-php-worker'],
                [
                    '.gitignore',
                    'Caddyfile',
                    'compose.yaml',
                    'config/extensions/debug-runtime.php',
                    'config/extensions/runtime.php',
                    'docker/host-user.php',
                    'docker/php/Dockerfile',
                    'docker/php/extensions',
                    'docker/xdebug.env',
                ],
            ],
            'rapira-worker' => [
                'rapira-worker',
                $requirements['rapira-worker'],
                [
                    '.gitignore',
                    'compose.yaml',
                    'config/extensions/debug-runtime.php',
                    'config/extensions/runtime.php',
                    'docker/host-user.php',
                    'docker/php/Dockerfile',
                    'docker/php/extensions',
                    'docker/xdebug.env',
                ],
            ],
            'road-runner' => [
                'road-runner',
                $requirements['road-runner'],
                [
                    '.gitignore',
                    '.rr.yaml',
                    'compose.yaml',
                    'config/extensions/debug-runtime.php',
                    'config/extensions/runtime.php',
                    'docker/host-user.php',
                    'docker/php/Dockerfile',
                    'docker/php/extensions',
                    'docker/xdebug.env',
                ],
            ],
        ];
    }

    /**
     * @return array<string, array{string, string, list<string>, array<string, string>}>
     */
    public static function workerSwitches(): array
    {
        $requirements = self::requirements();

        return [
            'franken-php-worker to rapira-worker' => [
                'franken-php-worker',
                'rapira-worker',
                [
                    'httpsoft/http-message',
                    'yii2-extensions/franken-php',
                ],
                $requirements['rapira-worker'],
            ],
            'franken-php-worker to road-runner' => [
                'franken-php-worker',
                'road-runner',
                [
                    'httpsoft/http-message',
                    'yii2-extensions/franken-php',
                ],
                $requirements['road-runner'],
            ],
            'rapira-worker to road-runner' => [
                'rapira-worker',
                'road-runner',
                [
                    'httpsoft/http-message',
                    'yii2-extensions/rapira',
                ],
                $requirements['road-runner'],
            ],
            'road-runner to franken-php-worker' => [
                'road-runner',
                'franken-php-worker',
                [
                    'httpsoft/http-message',
                    'yii2-extensions/road-runner',
                ],
                $requirements['franken-php-worker'],
            ],
        ];
    }

    /**
     * @return array{
     *     angie: array<string, string>,
     *     apache: array<string, string>,
     *     franken-php: array<string, string>,
     *     franken-php-worker: array<string, string>,
     *     nginx: array<string, string>,
     *     rapira: array<string, string>,
     *     rapira-worker: array<string, string>,
     *     road-runner: array<string, string>,
     * }
     */
    private static function layerFiles(): array
    {
        // every layer copies `layers/shared/project` into the project root and appends its stub to `.gitignore`.
        $shared = [
            '.gitignore' => 'layers/shared/stubs/gitignore',
            'config/extensions/debug-runtime.php' => 'layers/shared/project/config/extensions/debug-runtime.php',
            'docker/host-user.php' => 'layers/shared/project/docker/host-user.php',
            'docker/php/Dockerfile' => 'layers/shared/project/docker/php/Dockerfile',
            'docker/php/extensions' => 'layers/shared/project/docker/php/extensions',
            'docker/xdebug.env' => 'layers/shared/project/docker/xdebug.env',
        ];

        return [
            'angie' => [
                ...$shared,
                'compose.yaml' => 'layers/angie/compose.yaml',
                'docker/angie/default.conf' => 'layers/angie/docker/angie/default.conf',
            ],
            'apache' => [
                ...$shared,
                'compose.yaml' => 'layers/apache/compose.yaml',
                'public/.htaccess' => 'layers/apache/public/.htaccess',
            ],
            'franken-php' => [
                ...$shared,
                'Caddyfile' => 'layers/franken-php/Caddyfile',
                'compose.yaml' => 'layers/franken-php/compose.yaml',
            ],
            'franken-php-worker' => [
                ...$shared,
                'Caddyfile' => 'layers/franken-php/Caddyfile',
                'compose.yaml' => 'layers/franken-php-worker/compose.yaml',
                'config/extensions/runtime.php' => 'layers/franken-php-worker/config/extensions/runtime.php',
                'public/index.php' => 'layers/franken-php-worker/public/index.php',
            ],
            'nginx' => [
                ...$shared,
                'compose.yaml' => 'layers/nginx/compose.yaml',
                'docker/nginx/default.conf' => 'layers/nginx/docker/nginx/default.conf',
            ],
            'rapira' => [
                ...$shared,
                'compose.yaml' => 'layers/rapira/compose.yaml',
            ],
            'rapira-worker' => [
                ...$shared,
                'compose.yaml' => 'layers/rapira-worker/compose.yaml',
                'config/extensions/runtime.php' => 'layers/rapira-worker/config/extensions/runtime.php',
                'public/index.php' => 'layers/rapira-worker/public/index.php',
            ],
            'road-runner' => [
                ...$shared,
                '.rr.yaml' => 'layers/road-runner/.rr.yaml',
                'compose.yaml' => 'layers/road-runner/compose.yaml',
                'config/extensions/runtime.php' => 'layers/road-runner/config/extensions/runtime.php',
                'public/index.php' => 'layers/road-runner/public/index.php',
            ],
        ];
    }

    /**
     * @return array{
     *     franken-php-worker: array<string, string>,
     *     rapira-worker: array<string, string>,
     *     road-runner: array<string, string>,
     * }
     */
    private static function requirements(): array
    {
        return [
            'franken-php-worker' => [
                'httpsoft/http-message' => '^1.1',
                'yii2-extensions/franken-php' => '^0.6.2',
            ],
            'rapira-worker' => [
                'httpsoft/http-message' => '^1.1',
                'yii2-extensions/rapira' => '^0.1.3',
            ],
            'road-runner' => [
                'httpsoft/http-message' => '^1.1',
                'yii2-extensions/road-runner' => '^0.6.3',
            ],
        ];
    }
}
