<?php

declare(strict_types=1);

namespace SwagIndustries\Grpc\Tests;

use Amp\Cancellation;
use Amp\CancelledException;
use Amp\Http\Client\ApplicationInterceptor;
use Amp\Http\Client\DelegateHttpClient;
use Amp\Http\Client\HttpClientBuilder;
use Amp\Http\Client\Request;
use Amp\Http\Client\Response;
use Amp\TimeoutCancellation;
use Grpc\ChannelCredentials;
use Helloworld\GreeterClient;
use Helloworld\HelloRequest;
use PHPUnit\Framework\TestCase;

use function Amp\async;
use function Amp\delay;

/**
 * The client enforces the deadline on its own: here no server answers, nor resets the stream.
 */
class CallDeadlineTest extends TestCase
{
    public function testAUnaryCallEndsWithDeadlineExceeded(): void
    {
        $call = self::clientWithoutServer()->SayHello(self::request(), [], ['timeout' => 100_000]);
        $start = microtime(true);

        [$reply, $status] = self::withinOneSecond(fn () => $call->wait());

        $this->assertNull($reply);
        $this->assertSame(\Grpc\STATUS_DEADLINE_EXCEEDED, $status->code);
        $this->assertSame('Deadline Exceeded', $status->details);
        $this->assertGreaterThanOrEqual(0.09, microtime(true) - $start);
    }

    public function testGetFutureResolvesToNull(): void
    {
        $call = self::clientWithoutServer()->SayHello(self::request(), [], ['timeout' => 100_000]);

        $this->assertNull(self::withinOneSecond(fn () => $call->getFuture()->await()));
    }

    public function testTheReadOfAServerStreamEnds(): void
    {
        $call = self::clientWithoutServer()->ManyReply(self::request(), [], ['timeout' => 100_000]);

        $this->assertSame([], self::withinOneSecond(fn () => iterator_to_array($call->read(), false)));
    }

    public function testTheReadOfABidiStreamEnds(): void
    {
        $call = self::clientWithoutServer()->SayHelloBidiStream([], ['timeout' => 100_000]);
        $call->write(self::request());

        $this->assertSame([], self::withinOneSecond(fn () => iterator_to_array($call->read(), false)));
    }

    public function testTheWaitOfAClientStreamThrows(): void
    {
        $call = self::clientWithoutServer()->ManyGreats([], ['timeout' => 100_000]);
        $call->write(self::request());

        // Caught inside: withinOneSecond() also throws a CancelledException when it gives up
        $exception = self::withinOneSecond(function () use ($call) {
            try {
                $call->wait();
            } catch (CancelledException $exception) {
                return $exception;
            }

            return null;
        });

        $this->assertInstanceOf(CancelledException::class, $exception);
    }

    public function testWithoutDeadlineACallIsNotCancelled(): void
    {
        $call = self::clientWithoutServer()->ManyReply(self::request());

        try {
            // The call would wait the 5 s of the interceptor: the test gives up first
            async(fn () => iterator_to_array($call->read(), false))->await(new TimeoutCancellation(0.3, 'The test gave up'));
            $this->fail('The call without deadline ended');
        } catch (CancelledException $exception) {
            // With assertions enabled, amphp appends where the cancellation was created
            $this->assertStringStartsWith('The test gave up', (string) $exception->getPrevious()?->getMessage());
        } finally {
            $call->end();
        }
    }

    /**
     * A client whose requests never reach the network: they wait 5 s, unless their cancellation stops them first.
     */
    private static function clientWithoutServer(): GreeterClient
    {
        $httpClient = (new HttpClientBuilder())->intercept(new class implements ApplicationInterceptor {
            public function request(Request $request, Cancellation $cancellation, DelegateHttpClient $httpClient): Response
            {
                delay(5, cancellation: $cancellation);

                throw new \LogicException('The deadline did not cancel the request.');
            }
        })->build();

        return new GreeterClient('localhost:50051', [
            'credentials' => ChannelCredentials::createInsecure(),
            'httpClient' => $httpClient,
        ]);
    }

    /**
     * @template T
     *
     * @param \Closure(): T $operation
     *
     * @return T
     */
    private static function withinOneSecond(\Closure $operation): mixed
    {
        return async($operation)->await(new TimeoutCancellation(1, 'The deadline did not end the call within 1 second'));
    }

    private static function request(): HelloRequest
    {
        return (new HelloRequest())->setName('Maxime');
    }
}
