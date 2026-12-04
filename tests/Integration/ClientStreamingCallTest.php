<?php

declare(strict_types=1);

namespace SwagIndustries\Grpc\Tests\Integration;

use Helloworld\HelloReply;

class ClientStreamingCallTest extends IntegrationTestCase
{
    public function testWaitReturnsTheReplyToEveryWrittenMessage(): void
    {
        $call = $this->insecureClient()->ManyGreats();

        $reply = $this->withTimeout(function () use ($call) {
            $call->write(self::request('Alice'));
            $call->write(self::request('Bob'));
            $call->write(self::request('Carol'));
            $call->writesDone();

            return $call->wait();
        });

        $this->assertInstanceOf(HelloReply::class, $reply);
        $this->assertSame('Hello Alice, Bob, Carol', $reply->getMessage());
    }

    public function testMetadataIsSentAsRequestHeaders(): void
    {
        $call = $this->insecureClient()->ManyGreats(['x-custom' => ['swag']]);

        $reply = $this->withTimeout(function () use ($call) {
            $call->write(self::request('header:x-custom'));
            $call->writesDone();

            return $call->wait();
        });

        $this->assertSame('Hello x-custom=swag', $reply->getMessage());
    }

    public function testWaitWorksWhenNothingWasWritten(): void
    {
        $call = $this->insecureClient()->ManyGreats();

        $reply = $this->withTimeout(function () use ($call) {
            $call->writesDone();

            return $call->wait();
        });

        $this->assertSame('Hello ', $reply->getMessage());
    }

    public function testMessagesLargerThanTheHttp2FlowControlWindowAreSent(): void
    {
        // 3 × 100 KB exceeds the 64 KB initial HTTP/2 flow-control window.
        $names = [str_repeat('a', 100_000), str_repeat('b', 100_000), str_repeat('c', 100_000)];
        $call = $this->insecureClient()->ManyGreats();

        $reply = $this->withTimeout(function () use ($call, $names) {
            foreach ($names as $name) {
                $call->write(self::request($name));
            }
            $call->writesDone();

            return $call->wait();
        });

        $this->assertSame('Hello '.implode(', ', $names), $reply->getMessage());
    }
}
