<?php

declare(strict_types=1);

namespace yii2\framework\starter\runtime\tests;

use PHPUnit\Framework\Attributes\{DataProviderExternal, TestWith};
use PHPUnit\Framework\TestCase;
use RuntimeException;
use yii2\framework\starter\runtime\tests\Provider\RoadRunnerProvider;

use function array_search;
use function array_slice;
use function dirname;
use function explode;
use function file_get_contents;
use function implode;
use function preg_match;
use function preg_match_all;

/**
 * Tests for how the `road-runner` layer runs the image `ghcr.io/yii2-extensions/road-runner`: `compose.yaml` names the
 * image through `APP_IMAGE` with a default and builds none, keeps the start and the health check of the image with the
 * timings of the layers, and sets what the layer decides for Composer, Xdebug and the home of the user; `.rr.yaml` and
 * `compose.yaml` read the variables they share with the image, each with the default of the image (the log mode with
 * the text mode of development, where the image has JSON lines), so `.rr.yaml` also serves where nothing sets them.
 *
 * {@see RoadRunnerProvider} for test case data providers.
 */
final class RoadRunnerTest extends TestCase
{
    private const string COMPOSE = 'layers/road-runner/compose.yaml';

    public function testComposeFileRunsTheImageInsteadOfBuildingOne(): void
    {
        $values = self::values(self::COMPOSE);

        self::assertSame(
            [],
            self::matching('/^\s*(build|command|entrypoint|dockerfile):/', $values),
            'Build, command and entrypoint must be left to the image.',
        );
        self::assertSame(
            [],
            self::matching('/curl/', $values),
            'No value may depend on curl.',
        );
    }

    #[TestWith(['layers/road-runner/.rr.yaml'])]
    #[TestWith(['layers/road-runner/compose.yaml'])]
    public function testEveryVariableOfTheFileHasADefault(string $file): void
    {
        // the comments describe the forms, so only the values count.
        $content = implode("\n", self::values($file));

        $variables = preg_match_all('/\$\{/', $content);
        $withDefault = preg_match_all('/\$\{[A-Z][A-Z0-9_]*:-[^${}]+\}/', $content);

        self::assertGreaterThan(
            0,
            $variables,
            'File must read variables.',
        );
        self::assertSame(
            $variables,
            $withDefault,
            "Each variable must be written as '\${NAME:-default}'.",
        );
    }

    #[DataProviderExternal(RoadRunnerProvider::class, 'settingLines')]
    public function testFileHoldsTheSettingAsWritten(string $file, string $line): void
    {
        self::assertContains(
            $line,
            explode("\n", self::read($file)),
            'Line must be present as written.',
        );
    }

    public function testHealthCheckKeepsTheTestOfTheImageWithTheTimingsOfTheLayers(): void
    {
        $values = self::values(self::COMPOSE);
        $start = array_search('    healthcheck:', $values, true);

        self::assertIsInt(
            $start,
            'Service must declare a health check.',
        );

        $block = [];

        foreach (array_slice($values, $start + 1) as $line) {
            if (preg_match('/^ {6}\S/', $line) !== 1) {
                break;
            }

            $block[] = $line;
        }

        // without `test`, Compose keeps the check of the image and replaces only these values.
        self::assertSame(
            [
                '      interval: 10s',
                '      timeout: 3s',
                '      retries: 3',
                '      start_period: 30s',
                '      start_interval: 1s',
            ],
            $block,
            'Block must hold the timings only.',
        );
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
