<?php

declare(strict_types=1);

// Stands for FrankenPHP: hands the worker one request for the home page, prints the status, and stops it.
/**
 * @param callable(): void $handler
 */
function frankenphp_handle_request(callable $handler): bool
{
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = '/';

    $handler();

    fwrite(STDERR, 'status ' . http_response_code());

    return false;
}

return [];
