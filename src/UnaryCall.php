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

    // Google GRPC PHP Library API
    public function wait()
    {
        /** @var Response $result */
        $result = $this->future->await();

        $message = $this->computeResponse($result);

        if (200 === $result->getStatus()) {
            $status = Status::ok();
        } else {
            $status = Status::status($result->getStatus(), $result->getReason());
        }

        return [$message, $status];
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
        $data = substr($result->getBody()->buffer(), 5);
        $className = $this->className;
        $message = new $className();
        $message->mergeFromString($data);

        return $message;
    }
}
