<?php

declare(strict_types=1);

use yii2\extensions\psrbridge\http\Application;
use yii2\extensions\roadrunner\RoadRunner;

// Entry script of the `road-runner` layer of `yii2-framework/starter-runtime`, run by RoadRunner as a worker process:
// it builds the application once, then `RoadRunner::run()` hands it one request after another until RoadRunner stops
// the worker. Standard output carries the protocol between them, so nothing here may write to it.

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

// RoadRunner replaces the worker after `pool.max_jobs` requests of `.rr.yaml`, and also once memory reaches 90% of
// `memory_limit`: the runner then declines every new request, so RoadRunner hands it to a new worker.
exit((new RoadRunner(new Application($config)))->run());
