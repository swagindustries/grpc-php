<?php

declare(strict_types=1);

namespace SwagIndustries\Grpc\Tests\Integration;

use Amp\CancelledException;

/**
 * Calls have no time limit, unless the "timeout" option (in microseconds, as in Google's API)
 * gives them a deadline. When it passes, the server resets the stream, and the client cancels
 * the call: either can come first. tests/CallDeadlineTest.php checks the client alone.
 */
class DeadlineTest extends IntegrationTestCase
{
    public function testCallsHaveNoDeadlineByDefault(): void
    {
        [$reply] = $this->withTimeout(fn () => $this->insecureClient()->SayHello(self::request('deadline'))->wait());

        $this->assertSame('Hello no deadline', $reply->getMessage());
    }

    public function testTheDeadlineIsSentToTheServer(): void
    {
        $client = $this->insecureClient();

        [$reply] = $this->withTimeout(fn () => $client->SayHello(self::request('deadline'), [], ['timeout' => 3_000_000])->wait());
        $streamReplies = $this->withTimeout(
            fn () => iterator_to_array($client->ManyReply(self::request('deadline'), [], ['timeout' => 3_000_000])->read(), false),
        );

        foreach ([$reply, ...$streamReplies] as $message) {
            $this->assertMatchesRegularExpression('/^Hello deadline in (\d+)ms$/', $message->getMessage());
            $this->assertLessThanOrEqual(3000, (int) preg_replace('/\D/', '', $message->getMessage()));
        }
        $this->assertCount(1, $streamReplies);
    }

    public function testACallWithinItsDeadlineSucceeds(): void
    {
        $call = $this->insecureClient()->SayHello(self::request('sleep:10ms'), [], ['timeout' => 3_000_000]);

        [$reply, $status] = $this->withTimeout(fn () => $call->wait());

        $this->assertSame(\Grpc\STATUS_OK, $status->code);
        $this->assertSame('Hello sleep:10ms', $reply->getMessage());
    }

    public function testAUnaryCallPastItsDeadlineEndsWithDeadlineExceeded(): void
    {
        $call = $this->insecureClient()->SayHello(self::request('sleep:5s'), [], ['timeout' => 200_000]);

        [$reply, $status] = $this->withTimeout(fn () => $call->wait(), 2);

        $this->assertNull($reply);
        $this->assertSame(\Grpc\STATUS_DEADLINE_EXCEEDED, $status->code);
    }

    public function testGetFutureResolvesToNullPastTheDeadline(): void
    {
        $call = $this->insecureClient()->SayHello(self::request('sleep:5s'), [], ['timeout' => 200_000]);

        $this->assertNull($this->withTimeout(fn () => $call->getFuture()->await(), 2));
    }

    public function testAServerStreamEndsAtItsDeadline(): void
    {
        // The server sends a reply every 20ms until the call ends
        $call = $this->insecureClient()->ManyReply(self::request('forever'), [], ['timeout' => 300_000]);

        $messages = $this->withTimeout(function () use ($call) {
            $messages = [];
            foreach ($call->read() as $reply) {
                $messages[] = $reply->getMessage();
            }

            return $messages;
        }, 2);

        $this->assertNotEmpty($messages);
        $this->assertSame('Hello forever #1', $messages[0]);
    }

    public function testABidiStreamEndsAtItsDeadline(): void
    {
        $call = $this->insecureClient()->SayHelloBidiStream([], ['timeout' => 300_000]);

        $messages = $this->withTimeout(function () use ($call) {
            // No writesDone(): only the deadline ends the stream
            $call->write(self::request('Maxime'));
            $messages = [];
            foreach ($call->read() as $reply) {
                $messages[] = $reply->getMessage();
            }

            return $messages;
        }, 2);

        $this->assertSame(['Hello Maxime'], $messages);
    }

    public function testTheWaitOfAClientStreamPastItsDeadlineThrows(): void
    {
        $call = $this->insecureClient()->ManyGreats([], ['timeout' => 200_000]);
        // No writesDone(): only the deadline ends the call
        $call->write(self::request('Maxime'));

        // Caught inside: withTimeout() also throws a CancelledException when it gives up
        $exception = $this->withTimeout(function () use ($call) {
            try {
                $call->wait();
            } catch (CancelledException $exception) {
                return $exception;
            }

            return null;
        }, 2);

        // Whether the client cancelled the call first or the server reset the stream first
        $this->assertInstanceOf(CancelledException::class, $exception);
    }

    public function testAStreamEndsAtItsDeadlineEvenBeforeTheServerAnswers(): void
    {
        // Without any message, the server sends nothing, not even the response headers
        $call = $this->insecureClient()->SayHelloBidiStream([], ['timeout' => 200_000]);

        $messages = $this->withTimeout(fn () => iterator_to_array($call->read(), false), 2);

        $this->assertSame([], $messages);
    }
}
