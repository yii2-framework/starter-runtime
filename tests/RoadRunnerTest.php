<?php

declare(strict_types=1);

namespace yii2\framework\starter\runtime\tests;

use PHPUnit\Framework\Attributes\{DataProviderExternal, TestWith};
use PHPUnit\Framework\TestCase;
use RuntimeException;
use yii2\framework\starter\runtime\tests\Provider\RoadRunnerProvider;

use function dirname;
use function explode;
use function file_get_contents;
use function preg_match_all;
use function preg_replace;

/**
 * Tests for the variables `.rr.yaml` and `compose.yaml` of the `road-runner` layer share with the image
 * `ghcr.io/yii2-extensions/road-runner`: RoadRunner reads each one with the default of the image (the log mode with
 * the text mode of development, where the image has JSON lines), so the file serves
 * where nothing sets them, and the health check asks the status plugin where the configuration puts it.
 *
 * {@see RoadRunnerProvider} for test case data providers.
 */
final class RoadRunnerTest extends TestCase
{
    #[TestWith(['layers/road-runner/.rr.yaml'])]
    #[TestWith(['layers/road-runner/compose.yaml'])]
    public function testEveryVariableOfTheFileHasADefault(string $file): void
    {
        // the comments describe the forms, so only the values count.
        $content = preg_replace('/^\s*#.*$/m', '', self::read($file));

        self::assertIsString(
            $content,
            'Comments must be stripped.',
        );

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

    #[DataProviderExternal(RoadRunnerProvider::class, 'variableLines')]
    public function testFileReadsTheVariablesOfTheImageWithItsDefaults(string $file, string $line): void
    {
        self::assertContains(
            $line,
            explode("\n", self::read($file)),
            'Line must be present as written.',
        );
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
}
