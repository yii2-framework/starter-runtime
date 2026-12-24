<?php

declare(strict_types=1);

use HttpSoft\Message\{ResponseFactory, ServerRequestFactory, StreamFactory, UploadedFileFactory};
use Psr\Http\Message\{
    ResponseFactoryInterface,
    ServerRequestFactoryInterface,
    StreamFactoryInterface,
    UploadedFileFactoryInterface,
};
use Spiral\RoadRunner\Http\{PSR7Worker, PSR7WorkerInterface};
use Spiral\RoadRunner\Worker;
use yii\di\Container;

// Shipped by the `road-runner` layer of `yii2-framework/starter-runtime`: the PSR-17 factories of the PSR bridge, and
// the RoadRunner worker.
return [
    'container' => [
        'definitions' => [
            // a closure, because `Worker::create()` sends the later output of its process to standard error: only
            // `RoadRunner::run()` may call it, not a test or a command that loads `config/web.php`.
            PSR7WorkerInterface::class => static fn(Container $container): PSR7Worker => new PSR7Worker(
                Worker::create(),
                $container->get(ServerRequestFactoryInterface::class),
                $container->get(StreamFactoryInterface::class),
                $container->get(UploadedFileFactoryInterface::class),
            ),
            ResponseFactoryInterface::class => ResponseFactory::class,
            ServerRequestFactoryInterface::class => ServerRequestFactory::class,
            StreamFactoryInterface::class => StreamFactory::class,
            UploadedFileFactoryInterface::class => UploadedFileFactory::class,
        ],
    ],
];
