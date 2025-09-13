<?php

declare(strict_types=1);

namespace Grpc;

use Amp\Http\Client\HttpClient;
use Amp\Http\Client\Request;
use Amp\Http\Client\Response;
use Grpc\Protocol\GrpcStreamReader;

class ServerStreamingCall extends AbstractCall
{
    public function __construct(
        HttpClient $httpClient,
        private string $path,
        private \Google\Protobuf\Internal\Message $argument,
        /** @var array{0: class-string, 1: 'decode'} */
        private array $reply,
    ) {
        parent::__construct($httpClient);
        $this->request = new Request(
            $this->path,
            'POST',
            $this->pack($this->argument)
        );
        $this->request->setProtocolVersions(['2']);
        if (isset($options['headers'])) {
            $this->request->setHeaders($options['headers']);
        }
        $this->request->addHeader('Content-Type', 'application/grpc+proto');
        $this->request->addHeader('TE', 'trailers');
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
