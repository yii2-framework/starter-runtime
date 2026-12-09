<?php

declare(strict_types=1);

use HttpSoft\Message\{ResponseFactory, ServerRequestFactory, StreamFactory, UploadedFileFactory};
use Psr\Http\Message\{
    ResponseFactoryInterface,
    ServerRequestFactoryInterface,
    StreamFactoryInterface,
    UploadedFileFactoryInterface,
};

// The `franken-php-worker` layer of `yii2-framework/starter-runtime`: `config/web.php` merges this array into the
// `container` section, which the PSR bridge applies once, when the worker starts. The bridge creates the request of
// each iteration and converts the Yii response with these PSR-17 factories, implemented by `httpsoft/http-message`.
return [
    'definitions' => [
        ResponseFactoryInterface::class => ResponseFactory::class,
        ServerRequestFactoryInterface::class => ServerRequestFactory::class,
        StreamFactoryInterface::class => StreamFactory::class,
        UploadedFileFactoryInterface::class => UploadedFileFactory::class,
    ],
];
