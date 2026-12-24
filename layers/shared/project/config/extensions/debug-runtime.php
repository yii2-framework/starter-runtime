<?php

declare(strict_types=1);

use yii\debug\Module;

// Shipped by every runtime layer of `yii2-framework/starter-runtime`: lets the debugger answer the default gateway of
// the container network, where the requests to the published port come from. Another file declares the module.
return (static function (string|false $routeTable): array {
    // `compose.yaml` sets the variable in the container only. Without the debugger, options for a module that has no
    // class would make Yii throw when something asks for it.
    if (!class_exists(Module::class) || $routeTable === false || $routeTable === '') {
        return [];
    }

    // a table that is missing, unreadable or malformed leaves loopback only, never a wider range.
    $gateway = null;
    $lowestMetric = PHP_INT_MAX;
    $lines = is_file($routeTable) && is_readable($routeTable) ? file($routeTable, FILE_IGNORE_NEW_LINES) : false;

    foreach ($lines === false ? [] : $lines as $line) {
        // `Iface Destination Gateway Flags RefCnt Use Metric Mask ...`: a default route has destination and mask
        // `00000000` and the flags `RTF_UP` and `RTF_GATEWAY` (`0003`); the kernel prints the gateway as the hexadecimal
        // value of its four bytes read in the byte order of the machine.
        if (
            preg_match(
                '/^\S+\s+00000000\s+([[:xdigit:]]{8})\s+([[:xdigit:]]{4})\s+\d+\s+\d+\s+(\d+)\s+00000000(?:\s|$)/',
                $line,
                $route,
            ) !== 1
            || ((int) hexdec($route[2]) & 3) !== 3
            || (int) hexdec($route[1]) === 0
            || (int) $route[3] >= $lowestMetric
        ) {
            continue;
        }

        // with several default routes the kernel takes the one with the lowest metric.
        $lowestMetric = (int) $route[3];
        $gateway = inet_ntop(pack('L', (int) hexdec($route[1])));
    }

    // lists append under `ArrayHelper::merge()`: an `allowedIPs` of another file adds addresses and removes none.
    return [
        'modules' => [
            'debug' => [
                'allowedIPs' => is_string($gateway) ? ['127.0.0.1', '::1', $gateway] : ['127.0.0.1', '::1'],
            ],
        ],
    ];
})(getenv('DEBUG_ROUTE_TABLE'));
