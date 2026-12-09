<?php

declare(strict_types=1);

// Shipped by every layer of `yii2-framework/starter-runtime`: `config/web.php` merges this array into the `modules`
// section, and drops the debugger outside `dev`.
//
// A request to the port Docker publishes reaches the container from the default gateway of the container network, not
// from `127.0.0.1`, so the debugger would refuse it. `compose.yaml` sets `DEBUG_ROUTE_TABLE` in the container to the
// route table of the kernel; this file then allows loopback and that one gateway, read when the configuration loads.
// A missing, unreadable or unparsable table leaves loopback only, never a wider range. Without the variable, as on the
// host, the file adds nothing.
//
// This file is the only one that sets `allowedIPs`: `config/web.php` merges the fragments with
// `array_replace_recursive()`, which replaces list items by position, so a second file that sets it mixes both lists.
// To allow another address, add it here.
return (static function (string|false $routeTable): array {
    if ($routeTable === false || $routeTable === '') {
        return [];
    }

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

    return [
        'debug' => [
            'allowedIPs' => is_string($gateway) ? ['127.0.0.1', '::1', $gateway] : ['127.0.0.1', '::1'],
        ],
    ];
})(getenv('DEBUG_ROUTE_TABLE'));
