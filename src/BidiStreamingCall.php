<?php

declare(strict_types=1);

namespace Grpc;

use Amp\ByteStream\ReadableIterableStream;
use Amp\Http\Client\HttpClient;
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
        parent::__construct($httpClient, $options);
        $this->writeStream = new Queue();
        $this->request = RequestFactory::create(
            $this->path,
            StreamedContent::fromStream(new ReadableIterableStream($this->writeStream->iterate())),
            $metadata,
            $options,
            $this->deadline,
        );
        // No total size limit for the replies of a stream: see ServerStreamingCall.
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

    public function writesDone()
    {
        if (!$this->writeStream->isComplete()) {
            $this->writeStream->complete();
        }
    }

    public function write(\Google\Protobuf\Internal\Message $data)
    {
        // A write fails only once the call is over (ended, past its deadline, or failed): read() or wait() reports it.
        // Ignored, the failed future would otherwise raise an UnhandledFutureError in unrelated code.
        $this->writeStream->pushAsync($this->pack($data))->ignore();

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
