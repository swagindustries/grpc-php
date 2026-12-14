<?php

declare(strict_types=1);

namespace Grpc;

use Amp\Http\Client\HttpClient;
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
        parent::__construct($httpClient, $options);
        $this->request = RequestFactory::create($this->path, $this->pack($this->argument), $metadata, $options, $this->deadline);
        // The replies of a stream have no total size limit (amphp's default is 10 MiB). A limit of 0 would
        // also lift it, but amphp would then reopen the HTTP/2 flow-control window only once fully drained.
        $this->request->setBodySizeLimit(\PHP_INT_MAX);
    }

    /**
     * The replies. The generator ends when the server ends the stream, even with an error,
     * and when end() or the deadline cancels the call.
     */
    public function read(): \Generator
    {
        $response = $this->awaitResponse();
        if (null === $response) {
            return;
        }

        yield from (new GrpcStreamReader($this->reply[0], $response, $this->deadline))();
    }
}
