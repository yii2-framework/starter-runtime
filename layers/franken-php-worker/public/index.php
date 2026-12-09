<?php

declare(strict_types=1);

use yii2\extensions\frankenphp\FrankenPHP;
use yii2\extensions\psrbridge\http\Application;

// Entry script of the `franken-php-worker` layer of `yii2-framework/starter-runtime`, run by FrankenPHP in worker mode:
// it builds the application once, then `FrankenPHP::run()` hands it one request after another until the worker stops.

// the PSR bridge sends the session cookie, signed, in the response; PHP must not send one of its own.
ini_set('session.use_cookies', '0');

$env = getenv('YII_ENV');

defined('YII_ENV') || define('YII_ENV', is_string($env) && $env !== '' ? $env : 'dev');
defined('YII_DEBUG') || define('YII_DEBUG', YII_ENV !== 'prod');

require __DIR__ . '/../vendor/autoload.php';

/** @var array<string, mixed> $config */
$config = require __DIR__ . '/../config/web.php';

// open the session when the application asks for it, as a classic server does, instead of before every request.
$config['useSession'] = false;

// the loop ends after `MAX_REQUESTS` requests (1000 when the environment does not set it) or once memory reaches 90%
// of `memory_limit`; the script then returns and FrankenPHP starts it again.
(new FrankenPHP(new Application($config)))->run();
