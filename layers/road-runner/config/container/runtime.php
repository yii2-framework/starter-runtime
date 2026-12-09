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

// The `road-runner` layer of `yii2-framework/starter-runtime`: `config/web.php` merges this array into the `container`
// section, which the PSR bridge applies once, when the worker starts. The PSR-17 factories, implemented by
// `httpsoft/http-message`, build the requests RoadRunner sends and convert the Yii responses. The closure creates the
// RoadRunner worker only when `RoadRunner::run()` asks for it: `Worker::create()` sends the later output of any process
// that calls it to standard error, so loading `config/web.php` elsewhere, as a test does, must not call it.
return [
    'definitions' => [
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
];
