<?php

declare(strict_types=1);

namespace Grpc;

use Amp\ByteStream\ReadableIterableStream;
use Amp\CancelledException;
use Amp\Http\Client\HttpClient;
use Amp\Http\Client\Response;
use Amp\Http\Client\StreamedContent;
use Amp\Pipeline\Queue;
use Google\Protobuf\Internal\Message;
use Grpc\Protocol\GrpcStreamReader;
use Grpc\Protocol\RequestFactory;

class ClientStreamingCall extends AbstractCall
{
    private Queue $writeStream;

    public function __construct(
        HttpClient $httpClient,
        private string $path,
        /** @var array{0: class-string, 1: 'decode'} */
        private array $reply,
        array $metadata = [],
        array $options = [],
    ) {
        parent::__construct($httpClient, $options);

        $this->writeStream = new Queue();
        $this->request = RequestFactory::create(
            $this->path,
            StreamedContent::fromStream(new ReadableIterableStream($this->writeStream->iterate())),
            $metadata,
            $options,
            $this->deadline,
        );
    }

    public function write(Message $data)
    {
        // A write fails only once the call is over (ended, past its deadline, or failed): read() or wait() reports it.
        // Ignored, the failed future would otherwise raise an UnhandledFutureError in unrelated code.
        $this->writeStream->pushAsync($this->pack($data))->ignore();

        if (null === $this->response) {
            $this->startRequest();
        }
    }

    public function writesDone()
    {
        if (!$this->writeStream->isComplete()) {
            $this->writeStream->complete();
        }
    }

    /**
     * @throws CancelledException when end() or the deadline cancelled the call
     */
    public function wait(): Message
    {
        if (null === $this->response) {
            $this->startRequest();
        }

        try {
            /** @var Response $response */
            $response = $this->response->await();
            $content = $response->getBody()->buffer();
        } catch (\Throwable $exception) {
            // Past the deadline, the server may reset the stream before the client cancels the call
            if (!$exception instanceof CancelledException && $this->deadline?->explains($exception)) {
                throw new CancelledException($exception);
            }

            throw $exception;
        }

        $reader = new GrpcStreamReader($this->reply[0], $response);

        return $reader->unpack($content)[0];
    }
}
