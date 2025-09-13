<?php

declare(strict_types=1);

namespace Grpc;

use Amp\ByteStream\ReadableIterableStream;
use Amp\Http\Client\HttpClient;
use Amp\Http\Client\Request;
use Amp\Http\Client\Response;
use Amp\Http\Client\StreamedContent;
use Amp\Pipeline\Queue;
use Grpc\Protocol\GrpcStreamReader;

class BidiStreamingCall extends AbstractCall
{
    private Queue $writeStream;

    public function __construct(
        /** @var array{0: class-string, 1: 'decode'} */
        private array $reply,
        HttpClient $httpClient,
        private string $path,
    ) {
        parent::__construct($httpClient);
        $this->writeStream = new Queue();
        $this->request = new Request(
            $this->path,
            'POST',
            StreamedContent::fromStream(new ReadableIterableStream($this->writeStream->iterate()))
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

    public function writesDone()
    {
        $this->writeStream->complete();
    }

    public function write(\Google\Protobuf\Internal\Message $data)
    {
        $this->writeStream->pushAsync($this->pack($data));

        if (null === $this->response) {
            $this->startRequest();
        }
    }

    public function end()
    {
        $this->writeStream->complete();
        parent::end();
    }
}
