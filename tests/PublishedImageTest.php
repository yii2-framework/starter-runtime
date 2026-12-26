<?php

declare(strict_types=1);

namespace yii2\framework\starter\runtime\tests;

use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use yii2\framework\starter\runtime\tests\Provider\PublishedImageProvider;

use function array_search;
use function array_slice;
use function dirname;
use function explode;
use function file_get_contents;
use function implode;
use function preg_match;
use function preg_match_all;
use function trim;

/**
 * Tests for how the `apache`, `franken-php`, `franken-php-worker`, `rapira`, `rapira-worker` and `road-runner` layers run
 * the published images `ghcr.io/yii2-extensions/apache`, `ghcr.io/yii2-extensions/frankenphp`,
 * `ghcr.io/yii2-extensions/rapira` and `ghcr.io/yii2-extensions/road-runner`: each `compose.yaml` builds `docker/php/Dockerfile` on the image `APP_IMAGE` names with a default, mounts only the project,
 * keeps the start and the health check of the image with the timings of the layers, and sets the variables of the image the layer
 * decides, each written as `${NAME:-default}` where a project may change it; `.rr.yaml` and `Caddyfile` read the
 * variables they share with the image with the defaults of the image; `public/.htaccess` of `apache` keeps only the
 * rules the image leaves open.
 *
 * {@see PublishedImageProvider} for test case data providers.
 */
final class PublishedImageTest extends TestCase
{
    #[DataProviderExternal(PublishedImageProvider::class, 'phpComposeFiles')]
    public function testComposeFileBuildsTheImageWithTheListedExtensionsOnEveryStart(string $file): void
    {
        $values = self::values($file);

        // `APP_IMAGE` is pinned as a setting line; the context holds `Dockerfile` and `extensions`.
        self::assertSame(
            [
                '      context: docker/php',
                '      args:',
            ],
            self::block($values, '    build:'),
            'Build must use the Dockerfile of the layers with the image as argument.',
        );
        // without it, `up` keeps an image already built and misses a changed list.
        self::assertContains(
            '    pull_policy: build',
            $values,
            'Every start must build again.',
        );
    }

    #[DataProviderExternal(PublishedImageProvider::class, 'composeFiles')]
    public function testComposeFileKeepsTheStartOfTheImage(string $file): void
    {
        $values = self::values($file);

        self::assertSame(
            [],
            self::matching('/^\s*(image|command|entrypoint|dockerfile):/', $values),
            'Image comes from the build; command and entrypoint must be left to the image.',
        );
        self::assertSame(
            [],
            self::matching('/curl/', $values),
            'No value may depend on curl.',
        );
    }

    #[DataProviderExternal(PublishedImageProvider::class, 'composeFiles')]
    public function testComposeFileLeavesTheHomeToTheImage(string $file): void
    {
        // the image gives a user that cannot write its home the private home `/run/yii2/home/<uid>`.
        self::assertSame(
            [],
            self::matching('/^\s*(HOME|COMPOSER_HOME):/', self::values($file)),
            'Home and Composer home must be left to the image.',
        );
    }

    #[DataProviderExternal(PublishedImageProvider::class, 'phpComposeFiles')]
    public function testComposeFileLoadsTheFileOfTheDebugLayerWhenItExists(string $file): void
    {
        $values = self::values($file);

        self::assertSame(
            [
                '      - path: docker/xdebug.env',
            ],
            self::block($values, '    env_file:'),
            'Only the file of the debug layer may be loaded.',
        );
        // without it, a project that does not take the layer would fail to start.
        self::assertContains(
            '        required: false',
            $values,
            'File must be optional.',
        );
    }

    #[DataProviderExternal(PublishedImageProvider::class, 'composeFiles')]
    public function testComposeFileMountsOnlyTheProject(string $file): void
    {
        self::assertSame(
            [
                '      - ./:/app',
            ],
            self::block(self::values($file), '    volumes:'),
            'Project must be the only volume.',
        );
        self::assertContains(
            '    working_dir: /app',
            self::values($file),
            'Working directory must be the project.',
        );
    }

    #[DataProviderExternal(PublishedImageProvider::class, 'phpComposeFiles')]
    public function testComposeFilePassesTheAddressOfThePublishedPort(string $file): void
    {
        self::assertContains(
            '      APP_URL: "${APP_URL:-http://localhost:${APP_PORT:-8080}}"',
            self::block(self::values($file), '    environment:'),
            'Default address must follow the published port.',
        );
    }

    #[DataProviderExternal(PublishedImageProvider::class, 'publishedPorts')]
    public function testComposeFilePublishesThePortOnBothLoopbackAddresses(string $file, string $port): void
    {
        self::assertSame(
            [
                "      - \"127.0.0.1:\${APP_PORT:-8080}:{$port}\"",
                "      - \"[::1]:\${APP_PORT:-8080}:{$port}\"",
            ],
            self::block(self::values($file), '    ports:'),
            'Only the loopback addresses, IPv4 and IPv6, may publish the port.',
        );
    }

    #[DataProviderExternal(PublishedImageProvider::class, 'phpComposeFiles')]
    public function testComposeFileStartsNoDebugSessionByItself(string $file): void
    {
        // Xdebug connects at every request while either variable is set, even empty.
        self::assertSame(
            [],
            self::matching('/^\s*(XDEBUG_SESSION|XDEBUG_TRIGGER)\b/', self::values($file)),
            'Debug session must be started by a trigger of the request.',
        );
    }

    #[DataProviderExternal(PublishedImageProvider::class, 'variableFiles')]
    public function testEveryVariableOfTheFileHasADefault(string $file): void
    {
        // the comments describe the forms, so only the values count.
        $content = implode("\n", self::values($file));

        // Compose and RoadRunner write `${NAME:-default}`, Caddy `{$NAME:default}`; a default may hold a variable. A
        // bare `$NAME` counts as a variable too, and has no default.
        $variables = preg_match_all(
            '/\$\{|\{\$|(?<!\{)\$[A-Za-z_]/',
            $content,
        );
        $withDefault = preg_match_all(
            '/\$\{[A-Z][A-Z0-9_]*:-(?!\})|\{\$[A-Z][A-Z0-9_]*:(?!\})/',
            $content,
        );

        self::assertGreaterThan(
            0,
            $variables,
            'File must read variables.',
        );
        self::assertSame(
            $variables,
            $withDefault,
            "Each variable must be written as '\${NAME:-default}', or '{\$NAME:default}' in a Caddyfile.",
        );
    }

    #[DataProviderExternal(PublishedImageProvider::class, 'settingLines')]
    public function testFileHoldsTheSettingAsWritten(string $file, string $line): void
    {
        self::assertContains(
            $line,
            explode("\n", self::read($file)),
            'Line must be present as written.',
        );
    }

    #[DataProviderExternal(PublishedImageProvider::class, 'composeFiles')]
    public function testHealthCheckKeepsTheTestOfTheImageWithTheTimingsOfTheLayers(string $file): void
    {
        // without `test`, Compose keeps the check of the image and replaces only these values.
        self::assertSame(
            [
                '      interval: 10s',
                '      timeout: 3s',
                '      retries: 3',
                '      start_period: 30s',
                '      start_interval: 1s',
            ],
            self::block(self::values($file), '    healthcheck:'),
            'Block must hold the timings only.',
        );
    }

    public function testHtaccessKeepsOnlyTheRulesTheImageLeavesOpen(): void
    {
        $directives = [];

        foreach (self::values('layers/apache/public/.htaccess') as $line) {
            if (trim($line) !== '') {
                $directives[] = $line;
            }
        }

        // the image routes the requests and sends the headers; `Inherit` keeps its rules after these.
        self::assertSame(
            [
                'RewriteEngine On',
                'RewriteOptions Inherit',
                'RewriteBase /',
                'RewriteRule (^|/)\.(?!well-known(/|$)) - [F]',
                'RewriteRule ^(?!index\.php(/|$)).*\.php(/|$) - [F]',
            ],
            $directives,
            'Directives must be the two refusals on top of the rules of the image.',
        );
    }

    /**
     * Returns the lines indented below the line `$key` of `$lines`, up to the next line indented less.
     *
     * @param list<string> $lines
     *
     * @return list<string>
     */
    private static function block(array $lines, string $key): array
    {
        $start = array_search($key, $lines, true);

        self::assertIsInt(
            $start,
            "Key '{$key}' must be declared.",
        );

        $block = [];

        foreach (array_slice($lines, $start + 1) as $line) {
            if (preg_match('/^ {6}\S/', $line) !== 1) {
                break;
            }

            $block[] = $line;
        }

        return $block;
    }

    /**
     * Returns the lines of `$lines` that match `$pattern`.
     *
     * @param list<string> $lines
     *
     * @return list<string>
     */
    private static function matching(string $pattern, array $lines): array
    {
        $matching = [];

        foreach ($lines as $line) {
            if (preg_match($pattern, $line) === 1) {
                $matching[] = $line;
            }
        }

        return $matching;
    }

    private static function read(string $file): string
    {
        $content = file_get_contents(dirname(__DIR__) . "/{$file}");

        if ($content === false) {
            throw new RuntimeException(
                "Unable to read '{$file}'.",
            );
        }

        return $content;
    }

    /**
     * Returns the lines of `$file` without its comment lines.
     *
     * @return list<string>
     */
    private static function values(string $file): array
    {
        $values = [];

        foreach (explode("\n", self::read($file)) as $line) {
            if (preg_match('/^\s*#/', $line) !== 1) {
                $values[] = $line;
            }
        }

        return $values;
    }
}
