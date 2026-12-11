<?php

declare(strict_types=1);

namespace SwagIndustries\Grpc\Tests\Integration;

/**
 * Calls have no time limit, unless the "timeout" option (in microseconds, as in Google's API)
 * gives them a deadline.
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

    public function testTheClientEnforcesTheDeadlineWhenTheServerIgnoresIt(): void
    {
        // The server answers after 2s, whatever the deadline
        $call = $this->insecureClient()->SayHello(self::request('stall:2s'), [], ['timeout' => 100_000]);

        [$reply, $status] = $this->withTimeout(fn () => $call->wait(), 1);

        $this->assertNull($reply);
        $this->assertSame(\Grpc\STATUS_DEADLINE_EXCEEDED, $status->code);
        // The status of the client, not "context deadline exceeded" from the server
        $this->assertSame('Deadline Exceeded', $status->details);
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

    public function testAStreamEndsAtItsDeadlineEvenBeforeTheServerAnswers(): void
    {
        // Without any message, the server sends nothing, not even the response headers
        $call = $this->insecureClient()->SayHelloBidiStream([], ['timeout' => 200_000]);

        $messages = $this->withTimeout(fn () => iterator_to_array($call->read(), false), 2);

        $this->assertSame([], $messages);
    }
}
