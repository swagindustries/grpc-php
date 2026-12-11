<?php

declare(strict_types=1);

namespace Grpc;

use Amp\CancelledException;
use Amp\CompositeCancellation;
use Amp\DeferredCancellation;
use Amp\Future;
use Amp\Http\Client\HttpClient;
use Amp\Http\Client\Request;
use Amp\Http\Client\Response;
use Grpc\Protocol\Deadline;

use function Amp\async;

abstract class AbstractCall
{
    protected ?Future $response = null;
    protected HttpClient $httpClient;
    protected DeferredCancellation $cancellation;
    protected ?Request $request = null;
    protected ?Deadline $deadline;

    /**
     * @param array{timeout?: int|float|numeric-string|null} $options options of the call: "timeout" sets its deadline, in microseconds
     */
    public function __construct(HttpClient $httpClient, array $options = [])
    {
        $this->httpClient = $httpClient;
        $this->cancellation = new DeferredCancellation();
        $this->deadline = Deadline::fromOptions($options);
    }

    protected function pack(\Google\Protobuf\Internal\Message $message)
    {
        $payload = $message->serializeToString();
        $payload = pack('CN', 0, strlen($payload)).$payload;

        return $payload;
    }

    public function end()
    {
        $this->cancellation->cancel();
    }

    protected function startRequest(): void
    {
        $cancellation = $this->cancellation->getCancellation();
        if (null !== $this->deadline) {
            $cancellation = new CompositeCancellation($cancellation, $this->deadline->getCancellation());
        }

        $response = async(fn () => $this->httpClient->request($this->request, $cancellation));
        $this->response = $response;
    }

    /**
     * Starts the call if needed and waits for the response headers.
     *
     * @return Response|null null when end() or the deadline cancelled the call before the server answered
     */
    protected function awaitResponse(): ?Response
    {
        if (null === $this->response) {
            $this->startRequest();
        }

        try {
            return $this->response->await();
        } catch (\Throwable $exception) {
            if ($exception instanceof CancelledException || $this->deadline?->explains($exception)) {
                return null;
            }

            throw $exception;
        }
    }
}
