<?php

declare(strict_types=1);

namespace SwagIndustries\Grpc\Tests\Integration;

class BidiStreamingCallTest extends IntegrationTestCase
{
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
