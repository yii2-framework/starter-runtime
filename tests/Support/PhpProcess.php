<?php

declare(strict_types=1);

namespace yii2\framework\starter\runtime\tests\Support;

use RuntimeException;

use function array_values;
use function fclose;
use function file_get_contents;
use function is_file;
use function is_resource;
use function proc_close;
use function proc_open;

use const PHP_BINARY;

/**
 * Runs the PHP binary of the suite in a child process, as Composer runs a script of the project with `@php`.
 */
final class PhpProcess
{
    /**
     * Runs PHP with the given arguments.
     *
     * @param string $directory Working directory of the child process; its output is written there, to `php.out` and
     * `php.err`.
     *
     * @throws RuntimeException if the process cannot be started or its output cannot be read.
     */
    public static function run(string $directory, string ...$arguments): CommandResult
    {
        $output = "{$directory}/php.out";
        $errorOutput = "{$directory}/php.err";

        $process = proc_open(
            [PHP_BINARY, ...array_values($arguments)],
            [
                0 => ['pipe', 'r'],
                1 => ['file', $output, 'w'],
                2 => ['file', $errorOutput, 'w'],
            ],
            $pipes,
            $directory,
        );

        if (!is_resource($process)) {
            throw new RuntimeException(
                'Unable to start PHP.',
            );
        }

        foreach ($pipes as $pipe) {
            fclose($pipe);
        }

        $exitCode = proc_close($process);

        return new CommandResult(
            $exitCode,
            self::contents($output),
            self::contents($errorOutput),
        );
    }

    private static function contents(string $file): string
    {
        $content = is_file($file) ? file_get_contents($file) : false;

        if ($content === false) {
            throw new RuntimeException(
                "Unable to read '{$file}'.",
            );
        }

        return $content;
    }
}
