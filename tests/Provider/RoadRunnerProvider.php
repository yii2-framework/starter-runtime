<?php

declare(strict_types=1);

namespace yii2\framework\starter\runtime\tests\Provider;

use yii2\framework\starter\runtime\tests\RoadRunnerTest;

/**
 * Data provider for {@see RoadRunnerTest} test cases.
 */
final class RoadRunnerProvider
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function settingLines(): array
    {
        return [
            '.rr.yaml endure.grace_period' => [
                'layers/road-runner/.rr.yaml',
                '  grace_period: "${ROADRUNNER_GRACE_PERIOD:-5}s"',
            ],
            '.rr.yaml http.address' => [
                'layers/road-runner/.rr.yaml',
                '  address: "${ROADRUNNER_HTTP_ADDRESS:-0.0.0.0:8080}"',
            ],
            '.rr.yaml http.static.dir' => [
                'layers/road-runner/.rr.yaml',
                '    dir: "${APP_PUBLIC_DIR:-public}"',
            ],
            '.rr.yaml logs.mode' => [
                'layers/road-runner/.rr.yaml',
                '  mode: "${ROADRUNNER_LOG_MODE:-development}"',
            ],
            '.rr.yaml rpc.listen' => [
                'layers/road-runner/.rr.yaml',
                '  listen: "${ROADRUNNER_RPC_ADDRESS:-tcp://127.0.0.1:6001}"',
            ],
            '.rr.yaml server.command' => [
                'layers/road-runner/.rr.yaml',
                '  command: "php -f ${APP_PUBLIC_DIR:-public}/index.php"',
            ],
            '.rr.yaml status.address' => [
                'layers/road-runner/.rr.yaml',
                '  address: "${ROADRUNNER_STATUS_ADDRESS:-127.0.0.1:2114}"',
            ],
            'compose.yaml environment COMPOSER_HOME' => [
                'layers/road-runner/compose.yaml',
                '      COMPOSER_HOME: /tmp/.composer',
            ],
            'compose.yaml environment HEALTHCHECK_PATH' => [
                'layers/road-runner/compose.yaml',
                '      HEALTHCHECK_PATH: "${HEALTHCHECK_PATH:-/health?plugin=http}"',
            ],
            'compose.yaml environment HOME' => [
                'layers/road-runner/compose.yaml',
                '      HOME: /tmp',
            ],
            'compose.yaml environment ROADRUNNER_GRACE_PERIOD' => [
                'layers/road-runner/compose.yaml',
                '      ROADRUNNER_GRACE_PERIOD: "${ROADRUNNER_GRACE_PERIOD:-5}"',
            ],
            'compose.yaml environment ROADRUNNER_HTTP_ADDRESS' => [
                'layers/road-runner/compose.yaml',
                '      ROADRUNNER_HTTP_ADDRESS: "${ROADRUNNER_HTTP_ADDRESS:-0.0.0.0:8080}"',
            ],
            'compose.yaml environment ROADRUNNER_LOG_MODE' => [
                'layers/road-runner/compose.yaml',
                '      ROADRUNNER_LOG_MODE: "${ROADRUNNER_LOG_MODE:-development}"',
            ],
            'compose.yaml environment ROADRUNNER_RPC_ADDRESS' => [
                'layers/road-runner/compose.yaml',
                '      ROADRUNNER_RPC_ADDRESS: "${ROADRUNNER_RPC_ADDRESS:-tcp://127.0.0.1:6001}"',
            ],
            'compose.yaml environment ROADRUNNER_STATUS_ADDRESS' => [
                'layers/road-runner/compose.yaml',
                '      ROADRUNNER_STATUS_ADDRESS: "${ROADRUNNER_STATUS_ADDRESS:-127.0.0.1:2114}"',
            ],
            'compose.yaml environment SKIP_COMPOSER_INSTALL' => [
                'layers/road-runner/compose.yaml',
                '      SKIP_COMPOSER_INSTALL: "${SKIP_COMPOSER_INSTALL:-true}"',
            ],
            'compose.yaml environment XDEBUG_MODE' => [
                'layers/road-runner/compose.yaml',
                '      XDEBUG_MODE: "${XDEBUG_MODE:-off}"',
            ],
            'compose.yaml image' => [
                'layers/road-runner/compose.yaml',
                '    image: "${APP_IMAGE:-ghcr.io/yii2-extensions/road-runner:8.5-debian-dev}"',
            ],
        ];
    }
}
