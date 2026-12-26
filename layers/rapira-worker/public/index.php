<?php

declare(strict_types=1);

use yii2\extensions\psrbridge\http\Application;
use yii2\extensions\rapira\Rapira;

// Entry script of the `rapira-worker` layer of `yii2-framework/starter-runtime`, run by each worker of Rapira: it
// builds the application once, then `Rapira::run()` hands it one request after another until the worker stops.

// the PSR bridge sends the session cookie, signed, in the response; PHP must not send one of its own.
ini_set('session.use_cookies', '0');

$env = getenv('YII_ENV');

defined('YII_ENV') || define('YII_ENV', is_string($env) && $env !== '' ? $env : 'dev');
defined('YII_DEBUG') || define('YII_DEBUG', YII_ENV !== 'prod');

require __DIR__ . '/../vendor/autoload.php';

/** @var array<string, mixed> $config */
$config = require __DIR__ . '/../config/web.php';

// Rapira runs the script again when it returns: after `RAPIRA_MAX_REQUESTS` requests, once memory reaches 90% of
// `memory_limit`, or after an action that calls `exit()`. `run()` detects the mode, so it also serves the others.
(new Rapira(new Application($config)))->run();
