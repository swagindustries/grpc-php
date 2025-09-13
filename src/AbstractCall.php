<?php

declare(strict_types=1);

namespace Grpc;

use Amp\DeferredCancellation;
use Amp\Future;
use Amp\Http\Client\HttpClient;
use Amp\Http\Client\Request;

use function Amp\async;

abstract class AbstractCall
{
    protected ?Future $response = null;
    protected HttpClient $httpClient;
    protected DeferredCancellation $cancellation;
    protected ?Request $request = null;

    public function __construct(HttpClient $httpClient)
    {
        $this->httpClient = $httpClient;
        $this->cancellation = new DeferredCancellation();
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
        $response = async(fn () => $this->httpClient->request($this->request, $this->cancellation->getCancellation()));
        $this->response = $response;
    }
}
