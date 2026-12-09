<?php

declare(strict_types=1);

namespace yii2\framework\starter\runtime\tests\Provider;

use yii2\framework\starter\runtime\tests\{LayerTest, ManifestTest};

/**
 * Data provider for {@see LayerTest} and {@see ManifestTest} test cases.
 */
final class LayerProvider
{
    /**
     * @return array<string, array{string, array<string, string>}>
     */
    public static function files(): array
    {
        $files = self::layerFiles();

        return [
            'apache' => [
                'apache',
                $files['apache'],
            ],
            'franken-php' => [
                'franken-php',
                $files['franken-php'],
            ],
            'nginx' => [
                'nginx',
                $files['nginx'],
            ],
        ];
    }

    /**
     * @return array<string, array{string, string, list<string>}>
     */
    public static function metadata(): array
    {
        return [
            'apache' => [
                'apache',
                'Apache with mod_php, run with Docker Compose.',
                ['docker'],
            ],
            'franken-php' => [
                'franken-php',
                'FrankenPHP in classic mode, run with Docker Compose.',
                ['docker'],
            ],
            'nginx' => [
                'nginx',
                'nginx with PHP-FPM, run with Docker Compose.',
                ['docker'],
            ],
        ];
    }

    /**
     * @return array<string, array{string, string, list<string>, array<string, string>}>
     */
    public static function switches(): array
    {
        $files = self::layerFiles();

        $apache = [
            'docker/apache/Dockerfile',
            'docker/apache/site.conf',
            'public/.htaccess',
        ];
        $frankenPhp = [
            'Caddyfile',
            'docker/franken-php/Dockerfile',
        ];
        $nginx = [
            'docker/nginx/default.conf',
            'docker/php-fpm/Dockerfile',
        ];

        return [
            'apache to franken-php' => [
                'apache',
                'franken-php',
                $apache,
                $files['franken-php'],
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
            'franken-php to nginx' => [
                'franken-php',
                'nginx',
                $frankenPhp,
                $files['nginx'],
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
        ];
    }

    /**
     * @return array{
     *     apache: array<string, string>,
     *     franken-php: array<string, string>,
     *     nginx: array<string, string>,
     * }
     */
    private static function layerFiles(): array
    {
        return [
            'apache' => [
                'compose.yaml' => 'layers/apache/compose.yaml',
                'docker/apache/Dockerfile' => 'layers/apache/docker/apache/Dockerfile',
                'docker/apache/site.conf' => 'layers/apache/docker/apache/site.conf',
                'public/.htaccess' => 'layers/apache/public/.htaccess',
            ],
            'franken-php' => [
                'Caddyfile' => 'layers/franken-php/Caddyfile',
                'compose.yaml' => 'layers/franken-php/compose.yaml',
                'docker/franken-php/Dockerfile' => 'layers/franken-php/docker/franken-php/Dockerfile',
            ],
            'nginx' => [
                'compose.yaml' => 'layers/nginx/compose.yaml',
                'docker/nginx/default.conf' => 'layers/nginx/docker/nginx/default.conf',
                'docker/php-fpm/Dockerfile' => 'layers/nginx/docker/php-fpm/Dockerfile',
            ],
        ];
    }
}
