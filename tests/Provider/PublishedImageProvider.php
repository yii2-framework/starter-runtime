<?php

declare(strict_types=1);

namespace yii2\framework\starter\runtime\tests\Provider;

use yii2\framework\starter\runtime\tests\PublishedImageTest;

use function in_array;

/**
 * Data provider for {@see PublishedImageTest} test cases.
 */
final class PublishedImageProvider
{
    /**
     * @return array<string, array{string}>
     */
    public static function composeFiles(): array
    {
        return [
            'apache' => ['layers/apache/compose.yaml'],
            'franken-php' => ['layers/franken-php/compose.yaml'],
            'franken-php-worker' => ['layers/franken-php-worker/compose.yaml'],
            'rapira' => ['layers/rapira/compose.yaml'],
            'rapira-worker' => ['layers/rapira-worker/compose.yaml'],
            'road-runner' => ['layers/road-runner/compose.yaml'],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function phpComposeFiles(): array
    {
        return [
            ...self::composeFiles(),
            'angie' => ['layers/angie/compose.yaml'],
            'nginx' => ['layers/nginx/compose.yaml'],
        ];
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function publishedPorts(): array
    {
        return [
            'angie' => [
                'layers/angie/compose.yaml',
                '80',
            ],
            'apache' => [
                'layers/apache/compose.yaml',
                '8080',
            ],
            'franken-php' => [
                'layers/franken-php/compose.yaml',
                '8080',
            ],
            'franken-php-worker' => [
                'layers/franken-php-worker/compose.yaml',
                '8080',
            ],
            'nginx' => [
                'layers/nginx/compose.yaml',
                '80',
            ],
            'rapira' => [
                'layers/rapira/compose.yaml',
                '8080',
            ],
            'rapira-worker' => [
                'layers/rapira-worker/compose.yaml',
                '8080',
            ],
            'road-runner' => [
                'layers/road-runner/compose.yaml',
                '8080',
            ],
        ];
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function settingLines(): array
    {
        return [
            ...self::angieLines(),
            ...self::apacheLines(),
            ...self::dockerfileLines(),
            ...self::frankenPhpLines(),
            ...self::nginxLines(),
            ...self::rapiraLines(),
            ...self::roadRunnerLines(),
            ...self::xdebugLines(),
            'xdebug-request docker/xdebug.env' => [
                'layers/xdebug-request/docker/xdebug.env',
                'PHP_XDEBUG_START_WITH_REQUEST=yes',
            ],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function variableFiles(): array
    {
        return [
            'angie compose.yaml' => ['layers/angie/compose.yaml'],
            'apache compose.yaml' => ['layers/apache/compose.yaml'],
            'franken-php Caddyfile' => ['layers/franken-php/Caddyfile'],
            'franken-php compose.yaml' => ['layers/franken-php/compose.yaml'],
            'franken-php-worker compose.yaml' => ['layers/franken-php-worker/compose.yaml'],
            'nginx compose.yaml' => ['layers/nginx/compose.yaml'],
            'rapira compose.yaml' => ['layers/rapira/compose.yaml'],
            'rapira-worker compose.yaml' => ['layers/rapira-worker/compose.yaml'],
            'road-runner .rr.yaml' => ['layers/road-runner/.rr.yaml'],
            'road-runner compose.yaml' => ['layers/road-runner/compose.yaml'],
        ];
    }

    /**
     * @return array<string, array{string, string}>
     */
    private static function angieLines(): array
    {
        $file = 'layers/angie/compose.yaml';

        return [
            'angie compose.yaml app build argument APP_IMAGE' => [
                $file,
                '        APP_IMAGE: "${APP_IMAGE:-ghcr.io/yii2-extensions/fpm:8.5-debian-dev}"',
            ],
            'angie compose.yaml environment PHP_DISPLAY_ERRORS' => [
                $file,
                '      PHP_DISPLAY_ERRORS: "${PHP_DISPLAY_ERRORS:-1}"',
            ],
            'angie compose.yaml environment SKIP_COMPOSER_INSTALL' => [
                $file,
                '      SKIP_COMPOSER_INSTALL: "${SKIP_COMPOSER_INSTALL:-true}"',
            ],
            'angie default.conf FastCGI read timeout' => [
                'layers/angie/docker/angie/default.conf',
                '        fastcgi_read_timeout 1h;',
            ],
            'angie default.conf other PHP files refused in any case' => [
                'layers/angie/docker/angie/default.conf',
                '    location ~* \.php$ {',
            ],
            'angie compose.yaml web depends on a healthy app' => [
                $file,
                '        condition: service_healthy',
            ],
            'angie compose.yaml web image' => [
                $file,
                '    image: "${WEB_IMAGE:-docker.angie.software/angie:minimal}"',
            ],
            'angie compose.yaml web mounts the server block' => [
                $file,
                '      - ./docker/angie/default.conf:/etc/angie/http.d/default.conf:ro',
            ],
            'angie compose.yaml web stop_signal' => [
                $file,
                '    stop_signal: SIGQUIT',
            ],
        ];
    }

    /**
     * @return array<string, array{string, string}>
     */
    private static function apacheLines(): array
    {
        $file = 'layers/apache/compose.yaml';

        return [
            'apache compose.yaml environment APACHE_HTTP_PORT' => [
                $file,
                '      APACHE_HTTP_PORT: "${APACHE_HTTP_PORT:-8080}"',
            ],
            'apache compose.yaml environment APACHE_SSL_ENABLED' => [
                $file,
                '      APACHE_SSL_ENABLED: "${APACHE_SSL_ENABLED:-false}"',
            ],
            'apache compose.yaml environment APACHE_STATIC_CACHE_MAX_AGE' => [
                $file,
                '      APACHE_STATIC_CACHE_MAX_AGE: "${APACHE_STATIC_CACHE_MAX_AGE:-0}"',
            ],
            'apache compose.yaml environment APP_BASE_DIR' => [
                $file,
                '      APP_BASE_DIR: /app',
            ],
            'apache compose.yaml environment APP_PUBLIC_DIR' => [
                $file,
                '      APP_PUBLIC_DIR: public',
            ],
            'apache compose.yaml environment ENABLE_HEALTH_ENDPOINT' => [
                $file,
                '      ENABLE_HEALTH_ENDPOINT: "${ENABLE_HEALTH_ENDPOINT:-false}"',
            ],
            'apache compose.yaml environment PHP_DISPLAY_ERRORS' => [
                $file,
                '      PHP_DISPLAY_ERRORS: "${PHP_DISPLAY_ERRORS:-1}"',
            ],
            'apache compose.yaml environment SKIP_COMPOSER_INSTALL' => [
                $file,
                '      SKIP_COMPOSER_INSTALL: "${SKIP_COMPOSER_INSTALL:-true}"',
            ],
            'apache compose.yaml build argument APP_IMAGE' => [
                $file,
                '        APP_IMAGE: "${APP_IMAGE:-ghcr.io/yii2-extensions/apache:8.5-debian-dev}"',
            ],
        ];
    }

    /**
     * @return array<string, array{string, string}>
     */
    private static function dockerfileLines(): array
    {
        $file = 'layers/shared/project/docker/php/Dockerfile';

        return [
            'Dockerfile argument APP_IMAGE' => [
                $file,
                'ARG APP_IMAGE',
            ],
            'Dockerfile argument APP_IMAGE without a default is intended' => [
                $file,
                '# check=skip=InvalidDefaultArgInFrom',
            ],
            'Dockerfile base image' => [
                $file,
                'FROM ${APP_IMAGE}',
            ],
            'Dockerfile install as root' => [
                $file,
                'USER root',
            ],
            'Dockerfile runs as the user of the image' => [
                $file,
                'USER www-data',
            ],
        ];
    }

    /**
     * @return array<string, array{string, string}>
     */
    private static function frankenPhpLines(): array
    {
        $caddyfile = 'layers/franken-php/Caddyfile';
        $lines = [
            'Caddyfile admin' => [
                $caddyfile,
                "\t" . 'admin {$FRANKENPHP_ADMIN_ADDRESS:off}',
            ],
            'Caddyfile health path' => [
                $caddyfile,
                "\t\t" . 'path {$HEALTHCHECK_PATH:/.healthz}',
            ],
            'Caddyfile health remote_ip' => [
                $caddyfile,
                "\t\t" . 'remote_ip 127.0.0.1 ::1',
            ],
            'Caddyfile max_requests' => [
                $caddyfile,
                "\t\t" . 'max_requests {$FRANKENPHP_MAX_REQUESTS:0}',
            ],
            'Caddyfile mode' => [
                $caddyfile,
                "\t\t" . 'import frankenphp-mode-{$FRANKENPHP_MODE:classic}',
            ],
            'Caddyfile root' => [
                $caddyfile,
                "\t" . 'root {$APP_PUBLIC_DIR:public}',
            ],
            'Caddyfile site' => [
                $caddyfile,
                'http://:{$FRANKENPHP_HTTP_PORT:8080} {',
            ],
            'Caddyfile worker file' => [
                $caddyfile,
                "\t\t" . 'file {$APP_PUBLIC_DIR:public}/index.php',
            ],
            'Caddyfile worker num' => [
                $caddyfile,
                "\t\t" . 'num {$FRANKENPHP_WORKER_COUNT:0}',
            ],
            'franken-php-worker compose.yaml environment FRANKENPHP_ADMIN_ADDRESS' => [
                'layers/franken-php-worker/compose.yaml',
                '      FRANKENPHP_ADMIN_ADDRESS: "${FRANKENPHP_ADMIN_ADDRESS:-unix//tmp/frankenphp-admin.sock}"',
            ],
            'franken-php-worker compose.yaml environment FRANKENPHP_MODE' => [
                'layers/franken-php-worker/compose.yaml',
                '      FRANKENPHP_MODE: worker',
            ],
            'franken-php compose.yaml environment FRANKENPHP_ADMIN_ADDRESS' => [
                'layers/franken-php/compose.yaml',
                '      FRANKENPHP_ADMIN_ADDRESS: "${FRANKENPHP_ADMIN_ADDRESS:-off}"',
            ],
        ];

        foreach (['franken-php', 'franken-php-worker'] as $layer) {
            $compose = "layers/{$layer}/compose.yaml";

            foreach (
                [
                    'FRANKENPHP_HTTP_PORT' => '8080',
                    'FRANKENPHP_MAX_REQUESTS' => '0',
                    'FRANKENPHP_STOP_TIMEOUT' => '7',
                    'HEALTHCHECK_PATH' => '/.healthz',
                    'PHP_DISPLAY_ERRORS' => '1',
                    'SKIP_COMPOSER_INSTALL' => 'true',
                ] as $name => $default
            ) {
                $lines["{$layer} compose.yaml environment {$name}"] = [
                    $compose,
                    "      {$name}: \"\${{$name}:-{$default}}\"",
                ];
            }

            $lines["{$layer} compose.yaml build argument APP_IMAGE"] = [
                $compose,
                '        APP_IMAGE: "${APP_IMAGE:-ghcr.io/yii2-extensions/frankenphp:8.5-debian-dev}"',
            ];
        }

        return $lines;
    }

    /**
     * @return array<string, array{string, string}>
     */
    private static function nginxLines(): array
    {
        $file = 'layers/nginx/compose.yaml';

        return [
            'nginx compose.yaml app build argument APP_IMAGE' => [
                $file,
                '        APP_IMAGE: "${APP_IMAGE:-ghcr.io/yii2-extensions/fpm:8.5-debian-dev}"',
            ],
            'nginx compose.yaml environment PHP_DISPLAY_ERRORS' => [
                $file,
                '      PHP_DISPLAY_ERRORS: "${PHP_DISPLAY_ERRORS:-1}"',
            ],
            'nginx compose.yaml environment SKIP_COMPOSER_INSTALL' => [
                $file,
                '      SKIP_COMPOSER_INSTALL: "${SKIP_COMPOSER_INSTALL:-true}"',
            ],
            'nginx default.conf FastCGI read timeout' => [
                'layers/nginx/docker/nginx/default.conf',
                '        fastcgi_read_timeout 1h;',
            ],
            'nginx default.conf other PHP files refused in any case' => [
                'layers/nginx/docker/nginx/default.conf',
                '    location ~* \.php$ {',
            ],
            'nginx compose.yaml web depends on a healthy app' => [
                $file,
                '        condition: service_healthy',
            ],
            'nginx compose.yaml web image' => [
                $file,
                '    image: "${WEB_IMAGE:-nginx:stable-alpine}"',
            ],
        ];
    }

    /**
     * @return array<string, array{string, string}>
     */
    private static function rapiraLines(): array
    {
        $lines = [
            'rapira compose.yaml environment PHP_DISPLAY_ERRORS' => [
                'layers/rapira/compose.yaml',
                '      PHP_DISPLAY_ERRORS: "${PHP_DISPLAY_ERRORS:-1}"',
            ],
            'rapira-worker compose.yaml environment RAPIRA_MAX_REQUESTS' => [
                'layers/rapira-worker/compose.yaml',
                '      RAPIRA_MAX_REQUESTS: "${RAPIRA_MAX_REQUESTS:-0}"',
            ],
            'rapira-worker compose.yaml environment RAPIRA_MODE' => [
                'layers/rapira-worker/compose.yaml',
                '      RAPIRA_MODE: worker',
            ],
        ];

        foreach (['rapira', 'rapira-worker'] as $layer) {
            $compose = "layers/{$layer}/compose.yaml";

            foreach (
                [
                    'RAPIRA_HTTP_PORT' => '8080',
                    'RAPIRA_LOG_LEVEL' => 'info',
                    'RAPIRA_STATUS_ADDRESS' => '127.0.0.1:2114',
                    'RAPIRA_STOP_TIMEOUT' => '7',
                    'SKIP_COMPOSER_INSTALL' => 'true',
                ] as $name => $default
            ) {
                $lines["{$layer} compose.yaml environment {$name}"] = [
                    $compose,
                    "      {$name}: \"\${{$name}:-{$default}}\"",
                ];
            }

            $lines["{$layer} compose.yaml build argument APP_IMAGE"] = [
                $compose,
                '        APP_IMAGE: "${APP_IMAGE:-ghcr.io/yii2-extensions/rapira:8.5-debian-dev}"',
            ];
        }

        return $lines;
    }

    /**
     * @return array<string, array{string, string}>
     */
    private static function roadRunnerLines(): array
    {
        $compose = 'layers/road-runner/compose.yaml';
        $rr = 'layers/road-runner/.rr.yaml';

        return [
            'road-runner .rr.yaml endure.grace_period' => [
                $rr,
                '  grace_period: "${ROADRUNNER_GRACE_PERIOD:-5}s"',
            ],
            'road-runner .rr.yaml http.address' => [
                $rr,
                '  address: "${ROADRUNNER_HTTP_ADDRESS:-0.0.0.0:8080}"',
            ],
            'road-runner .rr.yaml http.middleware' => [
                $rr,
                '  middleware: [headers, static, compression]',
            ],
            'road-runner .rr.yaml http.static.dir' => [
                $rr,
                '    dir: "${APP_PUBLIC_DIR:-public}"',
            ],
            'road-runner .rr.yaml logs.mode' => [
                $rr,
                '  mode: "${ROADRUNNER_LOG_MODE:-development}"',
            ],
            'road-runner .rr.yaml rpc.listen' => [
                $rr,
                '  listen: "${ROADRUNNER_RPC_ADDRESS:-tcp://127.0.0.1:6001}"',
            ],
            'road-runner .rr.yaml server.command' => [
                $rr,
                '  command: "php -f ${APP_PUBLIC_DIR:-public}/index.php"',
            ],
            'road-runner .rr.yaml status.address' => [
                $rr,
                '  address: "${ROADRUNNER_STATUS_ADDRESS:-127.0.0.1:2114}"',
            ],
            'road-runner compose.yaml environment HEALTHCHECK_PATH' => [
                $compose,
                '      HEALTHCHECK_PATH: "${HEALTHCHECK_PATH:-/health?plugin=http}"',
            ],
            'road-runner compose.yaml environment ROADRUNNER_GRACE_PERIOD' => [
                $compose,
                '      ROADRUNNER_GRACE_PERIOD: "${ROADRUNNER_GRACE_PERIOD:-5}"',
            ],
            'road-runner compose.yaml environment ROADRUNNER_HTTP_ADDRESS' => [
                $compose,
                '      ROADRUNNER_HTTP_ADDRESS: "${ROADRUNNER_HTTP_ADDRESS:-0.0.0.0:8080}"',
            ],
            'road-runner compose.yaml environment ROADRUNNER_LOG_MODE' => [
                $compose,
                '      ROADRUNNER_LOG_MODE: "${ROADRUNNER_LOG_MODE:-development}"',
            ],
            'road-runner compose.yaml environment ROADRUNNER_RPC_ADDRESS' => [
                $compose,
                '      ROADRUNNER_RPC_ADDRESS: "${ROADRUNNER_RPC_ADDRESS:-tcp://127.0.0.1:6001}"',
            ],
            'road-runner compose.yaml environment ROADRUNNER_STATUS_ADDRESS' => [
                $compose,
                '      ROADRUNNER_STATUS_ADDRESS: "${ROADRUNNER_STATUS_ADDRESS:-127.0.0.1:2114}"',
            ],
            'road-runner compose.yaml environment SKIP_COMPOSER_INSTALL' => [
                $compose,
                '      SKIP_COMPOSER_INSTALL: "${SKIP_COMPOSER_INSTALL:-true}"',
            ],
            'road-runner compose.yaml build argument APP_IMAGE' => [
                $compose,
                '        APP_IMAGE: "${APP_IMAGE:-ghcr.io/yii2-extensions/road-runner:8.5-debian-dev}"',
            ],
        ];
    }

    /**
     * @return array<string, array{string, string}>
     */
    private static function xdebugLines(): array
    {
        $lines = [];

        foreach (['angie', 'apache', 'franken-php', 'franken-php-worker', 'nginx', 'rapira', 'rapira-worker', 'road-runner'] as $layer) {
            $compose = "layers/{$layer}/compose.yaml";
            $mode = in_array($layer, ['franken-php-worker', 'rapira-worker', 'road-runner'], true) ? 'off' : 'develop,debug';

            $lines["{$layer} XDEBUG_MODE"] = [
                $compose,
                "      XDEBUG_MODE: \"\${XDEBUG_MODE:-{$mode}}\"",
            ];
            $lines["{$layer} XDEBUG_CONFIG"] = [
                $compose,
                '      XDEBUG_CONFIG: "${XDEBUG_CONFIG:-client_host=host.docker.internal client_port=9003}"',
            ];
            $lines["{$layer} PHP_IDE_CONFIG"] = [
                $compose,
                '      PHP_IDE_CONFIG: "serverName=${PHP_IDE_SERVER:-app}"',
            ];
            $lines["{$layer} extra_hosts"] = [
                $compose,
                '      - host.docker.internal:host-gateway',
            ];
        }

        return $lines;
    }
}
