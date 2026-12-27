<?php

declare(strict_types=1);

use HttpSoft\Message\ServerRequest;
use Psr\Http\Message\{ResponseInterface, ServerRequestInterface};
use Spiral\RoadRunner\Http\PSR7WorkerInterface;
use Spiral\RoadRunner\{Worker, WorkerInterface};

// Stands for RoadRunner: hands the worker one request for the home page, prints the status, and stops it.
$worker = new class implements PSR7WorkerInterface {
    private bool $served = false;

    public function getWorker(): WorkerInterface
    {
        return Worker::create();
    }

    public function respond(ResponseInterface $response): void
    {
        fwrite(STDERR, "status {$response->getStatusCode()}");
    }

    public function waitRequest(): ServerRequestInterface|null
    {
        if ($this->served) {
            return null;
        }

        $this->served = true;

        return new ServerRequest(method: 'GET', uri: 'http://localhost/');
    }
};

return ['container' => ['definitions' => [PSR7WorkerInterface::class => static fn(): PSR7WorkerInterface => $worker]]];
