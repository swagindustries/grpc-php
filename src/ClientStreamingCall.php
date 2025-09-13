<?php

declare(strict_types=1);

namespace Grpc;

use Amp\ByteStream\ReadableIterableStream;
use Amp\Http\Client\HttpClient;
use Amp\Http\Client\Request;
use Amp\Http\Client\Response;
use Amp\Http\Client\StreamedContent;
use Amp\Pipeline\Queue;
use Google\Protobuf\Internal\Message;
use Grpc\Protocol\GrpcStreamReader;

class ClientStreamingCall extends AbstractCall
{
    private Queue $writeStream;

    public function __construct(
        HttpClient $httpClient,
        private string $path,
        /** @var array{0: class-string, 1: 'decode'} */
        private array $reply,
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

    public function write(Message $data)
    {
        $this->writeStream->pushAsync($this->pack($data));

        if (null === $this->response) {
            $this->startRequest();
        }
    }

    public function writesDone()
    {
        $this->writeStream->complete();
    }

    public function wait(): Message
    {
        if (null === $this->response) {
            $this->startRequest();
        }
        /** @var Response $response */
        $response = $this->response->await();
        $content = $response->getBody()->buffer();

        $reader = new GrpcStreamReader($this->reply[0], $response);

        return $reader->unpack($content)[0];
    }
}
