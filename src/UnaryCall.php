<?php

declare(strict_types=1);

namespace Grpc;

use Amp\Future;
use Amp\Http\Client\Response;
use Google\Protobuf\Internal\Message;
use Grpc\Protocol\Deadline;

use function Amp\async;

class UnaryCall
{
    /**
     * @param Future<Response> $future   the HTTP response, cancelled by the deadline
     * @param Deadline|null    $deadline the deadline of the call, null without one
     */
    public function __construct(private Future $future, private string $className, private ?Deadline $deadline = null)
    {
    }

    /**
     * Google GRPC PHP Library API.
     *
     * @return array{0: Message|null, 1: Status} the reply (null when the server sent none, as on errors) and the gRPC status
     */
    public function wait()
    {
        $received = $this->receive();
        if (null === $received) {
            return [null, Status::deadlineExceeded()];
        }
        [$response, $message] = $received;

        return [$message, Status::fromResponse($response)];
    }

    /**
     * @return Future<Message|null> the reply, null when the server sent none (as on errors) or when the deadline passed
     */
    public function getFuture(): Future
    {
        return async(fn () => $this->receive()[1] ?? null);
    }

    /**
     * @return array{Response, Message|null}|null the response and its reply, null when the deadline passed first
     */
    private function receive(): ?array
    {
        try {
            /** @var Response $response */
            $response = $this->future->await();

            return [$response, $this->computeResponse($response)];
        } catch (\Throwable $exception) {
            if (!$this->deadline?->explains($exception)) {
                throw $exception;
            }

            return null;
        }
    }

    private function computeResponse(Response $result): ?Message
    {
        $body = $result->getBody()->buffer();
        if (strlen($body) < 5) {
            // No gRPC message, the server answered with an error status
            return null;
        }

        $data = substr($body, 5);
        $className = $this->className;
        $message = new $className();
        $message->mergeFromString($data);

        return $message;
    }
}
