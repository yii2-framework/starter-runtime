<?php

declare(strict_types=1);

namespace yii2\framework\starter\runtime\tests\Support;

/**
 * Exit code and output of one run of the `vendor/bin/scaffold` console application.
 */
final readonly class CommandResult
{
    public function __construct(
        public int $exitCode,
        public string $output,
        public string $errorOutput,
    ) {}
}
