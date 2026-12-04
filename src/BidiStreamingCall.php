<?php

declare(strict_types=1);

namespace Grpc;

use Amp\ByteStream\ReadableIterableStream;
use Amp\Http\Client\HttpClient;
use Amp\Http\Client\Response;
use Amp\Http\Client\StreamedContent;
use Amp\Pipeline\Queue;
use Grpc\Protocol\GrpcStreamReader;
use Grpc\Protocol\RequestFactory;

class BidiStreamingCall extends AbstractCall
{
    private Queue $writeStream;

    public function __construct(
        /** @var array{0: class-string, 1: 'decode'} */
        private array $reply,
        HttpClient $httpClient,
        private string $path,
        array $metadata = [],
        array $options = [],
    ) {
        parent::__construct($httpClient);
        $this->writeStream = new Queue();
        $this->request = RequestFactory::create(
            $this->path,
            StreamedContent::fromStream(new ReadableIterableStream($this->writeStream->iterate())),
            $metadata,
            $options,
        );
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
        if (!$this->writeStream->isComplete()) {
            $this->writeStream->complete();
        }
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
        $this->writesDone();
        parent::end();
    }
}
