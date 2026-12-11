<?php

declare(strict_types=1);

namespace SwagIndustries\Grpc\Tests\Integration;

use Helloworld\HelloReply;

class ServerStreamingCallTest extends IntegrationTestCase
{
    public function testReadYieldsEveryReply(): void
    {
        $call = $this->insecureClient()->ManyReply(self::request('Maxime'));

        $messages = $this->withTimeout(function () use ($call) {
            $messages = [];
            foreach ($call->read() as $reply) {
                $this->assertInstanceOf(HelloReply::class, $reply);
                $messages[] = $reply->getMessage();
            }

            return $messages;
        });

        $this->assertSame(['Hello Maxime #1', 'Hello Maxime #2', 'Hello Maxime #3'], $messages);
    }

    public function testRepliesLargerThanAnHttp2FrameAreReassembled(): void
    {
        $name = str_repeat('a', 100_000);
        $call = $this->insecureClient()->ManyReply(self::request($name));

        $messages = $this->withTimeout(function () use ($call) {
            $messages = [];
            foreach ($call->read() as $reply) {
                $messages[] = $reply->getMessage();
            }

            return $messages;
        });

        $this->assertSame(["Hello {$name} #1", "Hello {$name} #2", "Hello {$name} #3"], $messages);
    }

    public function testAStreamCanReceiveMoreThanTenMebibytes(): void
    {
        // amphp limits a response body to 10 MiB by default, which would cut a long stream.
        $call = $this->insecureClient()->ManyReply(self::request('large:12'));

        $sizes = $this->withTimeout(function () use ($call) {
            $sizes = [];
            foreach ($call->read() as $reply) {
                $sizes[] = \strlen($reply->getMessage());
            }

            return $sizes;
        });

        $this->assertSame(array_fill(0, 12, 1 << 20), $sizes);
    }

    public function testMetadataIsSentAsRequestHeaders(): void
    {
        $call = $this->insecureClient()->ManyReply(self::request('header:x-custom'), ['x-custom' => ['swag']]);

        $messages = $this->withTimeout(function () use ($call) {
            $messages = [];
            foreach ($call->read() as $reply) {
                $messages[] = $reply->getMessage();
            }

            return $messages;
        });

        $this->assertSame(['x-custom=swag'], $messages);
    }

    public function testEndStopsTheStream(): void
    {
        // The server sends replies to "forever" until the client cancels the call.
        $call = $this->insecureClient()->ManyReply(self::request('forever'));

        $messages = $this->withTimeout(function () use ($call) {
            $messages = [];
            foreach ($call->read() as $reply) {
                $messages[] = $reply->getMessage();
                if (3 === \count($messages)) {
                    $call->end();
                }
                if (\count($messages) > 10) {
                    $this->fail('end() did not stop the stream');
                }
            }

            return $messages;
        });

        $this->assertSame(['Hello forever #1', 'Hello forever #2', 'Hello forever #3'], \array_slice($messages, 0, 3));
    }
}
