<?php

declare(strict_types=1);

namespace Grpc;

use Amp\Future;
use Amp\Http\Client\Response;

use function Amp\async;

class UnaryCall
{
    public function __construct(private Future $future, private string $className)
    {
    }

    /**
     * Google GRPC PHP Library API.
     *
     * @return array{0: \Google\Protobuf\Internal\Message|null, 1: Status} the reply (null when the server sent none, as on errors) and the gRPC status
     */
    public function wait()
    {
        /** @var Response $result */
        $result = $this->future->await();

        $message = $this->computeResponse($result);

        return [$message, Status::fromResponse($result)];
    }

    public function getFuture(): Future
    {
        return async(function () {
            $result = $this->future->await();

            $message = $this->computeResponse($result);

            return $message;
        });
    }

    private function computeResponse(Response $result)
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
