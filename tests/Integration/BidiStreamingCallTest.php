<?php

declare(strict_types=1);

namespace SwagIndustries\Grpc\Tests\Integration;

use Amp\Future;
use Amp\TimeoutCancellation;

use function Amp\async;
use function Amp\delay;

class BidiStreamingCallTest extends IntegrationTestCase
{
    /**
     * Google's BidiStreamingCall::read() blocks the whole PHP process until a message
     * arrives, so a single process cannot read and write at the same time. Here, read()
     * only suspends its own coroutine: one coroutine writes while another one reads.
     */
    public function testReadingAndWritingRunInConcurrentCoroutines(): void
    {
        $call = $this->insecureClient()->SayHelloBidiStream();
        $events = [];

        $writer = async(function () use ($call, &$events) {
            foreach (['Alice', 'Bob', 'Carol'] as $name) {
                $events[] = "sent {$name}";
                $call->write(self::request($name));
                delay(0.1);
            }
            $call->writesDone();
        });

        $reader = async(function () use ($call, &$events) {
            foreach ($call->read() as $reply) {
                $events[] = "received {$reply->getMessage()}";
            }
        });

        Future\await([$writer, $reader], new TimeoutCancellation(self::TIMEOUT));

        // Each reply is received before the next message is sent: both coroutines were interleaved.
        $this->assertSame([
            'sent Alice',
            'received Hello Alice',
            'sent Bob',
            'received Hello Bob',
            'sent Carol',
            'received Hello Carol',
        ], $events);
    }

    public function testRepliesArriveWhileTheClientIsStillWriting(): void
    {
        $call = $this->insecureClient()->SayHelloBidiStream();

        $messages = $this->withTimeout(function () use ($call) {
            $messages = [];

            $call->write(self::request('Alice'));
            $replies = $call->read();
            $messages[] = $replies->current()->getMessage();

            $call->write(self::request('Bob'));
            $replies->next();
            $messages[] = $replies->current()->getMessage();

            $call->writesDone();
            $replies->next();
            $this->assertFalse($replies->valid(), 'The reply stream must end after writesDone()');

            return $messages;
        });

        $this->assertSame(['Hello Alice', 'Hello Bob'], $messages);
    }

    public function testWritesDoneEndsTheReplyStream(): void
    {
        $call = $this->insecureClient()->SayHelloBidiStream();

        $messages = $this->withTimeout(function () use ($call) {
            $call->write(self::request('Alice'));
            $call->write(self::request('Bob'));
            $call->write(self::request('Carol'));
            $call->writesDone();

            $messages = [];
            foreach ($call->read() as $reply) {
                $messages[] = $reply->getMessage();
            }

            return $messages;
        });

        $this->assertSame(['Hello Alice', 'Hello Bob', 'Hello Carol'], $messages);
    }

    public function testEndStopsTheStreamWhileWriting(): void
    {
        $call = $this->insecureClient()->SayHelloBidiStream();

        $valid = $this->withTimeout(function () use ($call) {
            $call->write(self::request('Alice'));
            $replies = $call->read();
            $this->assertSame('Hello Alice', $replies->current()->getMessage());

            $call->end();
            $replies->next();

            return $replies->valid();
        });

        $this->assertFalse($valid, 'The reply stream must end after end()');
    }

    public function testEndAfterWritesDone(): void
    {
        $call = $this->insecureClient()->SayHelloBidiStream();

        $messages = $this->withTimeout(function () use ($call) {
            $call->write(self::request('Alice'));
            $call->writesDone();

            $messages = [];
            foreach ($call->read() as $reply) {
                $messages[] = $reply->getMessage();
            }
            $call->end();

            return $messages;
        });

        $this->assertSame(['Hello Alice'], $messages);
    }

    public function testHeadersOptionIsSentAsRequestHeaders(): void
    {
        $call = $this->insecureClient()->SayHelloBidiStream([], ['headers' => ['x-custom' => 'swag']]);

        $messages = $this->withTimeout(function () use ($call) {
            $call->write(self::request('header:x-custom'));
            $call->writesDone();

            $messages = [];
            foreach ($call->read() as $reply) {
                $messages[] = $reply->getMessage();
            }

            return $messages;
        });

        $this->assertSame(['x-custom=swag'], $messages);
    }

    public function testMetadataIsSentAsRequestHeaders(): void
    {
        $call = $this->insecureClient()->SayHelloBidiStream(['x-custom' => ['swag']]);

        $messages = $this->withTimeout(function () use ($call) {
            $call->write(self::request('header:x-custom'));
            $call->writesDone();

            $messages = [];
            foreach ($call->read() as $reply) {
                $messages[] = $reply->getMessage();
            }

            return $messages;
        });

        $this->assertSame(['x-custom=swag'], $messages);
    }
}
