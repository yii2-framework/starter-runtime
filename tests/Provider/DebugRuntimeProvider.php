<?php

declare(strict_types=1);

namespace yii2\framework\starter\runtime\tests\Provider;

use yii2\framework\starter\runtime\tests\DebugRuntimeTest;

use function dirname;

/**
 * Data provider for {@see DebugRuntimeTest} test cases.
 *
 * Provides route tables of the kernel, files under `tests/Fixture/route`, with the addresses the debugger must allow.
 * `docker.txt` is the table of a container of the `apache` layer, copied byte for byte. The gateways are written as a
 * little-endian machine prints them, as the machines that run the suite do.
 */
final class DebugRuntimeProvider
{
    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function routeTables(): array
    {
        $fixture = dirname(__DIR__) . '/Fixture/route';
        $loopback = ['127.0.0.1', '::1'];

        return [
            'container' => [
                "{$fixture}/docker.txt",
                [...$loopback, '172.22.0.1'],
            ],
            'default route down' => [
                "{$fixture}/default-route-down.txt",
                $loopback,
            ],
            'default route without gateway' => [
                "{$fixture}/default-route-without-gateway.txt",
                $loopback,
            ],
            'directory' => [
                $fixture,
                $loopback,
            ],
            'header only' => [
                "{$fixture}/header-only.txt",
                $loopback,
            ],
            'malformed lines' => [
                "{$fixture}/malformed.txt",
                $loopback,
            ],
            'missing file' => [
                "{$fixture}/missing.txt",
                $loopback,
            ],
            'no default route' => [
                "{$fixture}/no-default-route.txt",
                $loopback,
            ],
            'three default routes, the lowest metric neither first nor last' => [
                "{$fixture}/three-default-routes.txt",
                [...$loopback, '172.22.0.1'],
            ],
            'unspecified gateway' => [
                "{$fixture}/unspecified-gateway.txt",
                $loopback,
            ],
        ];
    }
}
