<?php

declare(strict_types=1);

namespace Grpc;

use Amp\Http\Client\HttpClient;
use Amp\Http\Client\Response;
use Grpc\Protocol\GrpcStreamReader;
use Grpc\Protocol\RequestFactory;

class ServerStreamingCall extends AbstractCall
{
    public function __construct(
        HttpClient $httpClient,
        private string $path,
        private \Google\Protobuf\Internal\Message $argument,
        /** @var array{0: class-string, 1: 'decode'} */
        private array $reply,
        array $metadata = [],
        array $options = [],
    ) {
        parent::__construct($httpClient);
        $this->request = RequestFactory::create($this->path, $this->pack($this->argument), $metadata, $options);
    }

    public function read(): \Generator
    {
        if (null === $this->response) {
            $this->startRequest();
        }
        /** @var Response $response */
        $response = $this->response->await();
        yield from (new GrpcStreamReader($this->reply[0], $response))();
    }
}
