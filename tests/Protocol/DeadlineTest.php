<?php

declare(strict_types=1);

namespace SwagIndustries\Grpc\Tests\Protocol;

use Grpc\Exception\WrongConfigurationException;
use Grpc\Protocol\Deadline;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function Amp\delay;

class DeadlineTest extends TestCase
{
    public function testWithoutTimeoutTheCallHasNoDeadline(): void
    {
        $this->assertNull(Deadline::fromOptions([]));
        $this->assertNull(Deadline::fromOptions(['timeout' => null]));
    }

    /**
     * @return iterable<string, array{int|float|string, string}>
     */
    public static function provideTimeouts(): iterable
    {
        yield 'one microsecond' => [1, '1u'];
        yield 'largest value in microseconds' => [99_999_999, '99999999u'];
        yield 'too many digits for microseconds' => [100_000_000, '100000m'];
        yield 'rounded up to the next millisecond' => [100_000_001, '100001m'];
        yield 'fraction of a microsecond' => [1.5, '2u'];
        yield 'numeric string' => ['250000', '250000u'];
        yield 'too many digits for milliseconds' => [100_000_000_000, '100000S'];
        yield 'largest value in hours' => [99_999_999 * 3_600_000_000, '99999999H'];
        yield 'longer than grpc-timeout can carry' => [1e30, '99999999H'];
        yield 'zero is a deadline already passed' => [0, '1u'];
        yield 'negative' => [-5, '1u'];
    }

    #[DataProvider('provideTimeouts')]
    public function testTheTimeoutIsEncodedForTheGrpcTimeoutHeader(int|float|string $timeout, string $header): void
    {
        $this->assertSame($header, Deadline::fromOptions(['timeout' => $timeout])->toHeader());
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function provideInvalidTimeouts(): iterable
    {
        yield 'duration string' => ['5s'];
        yield 'infinite' => [\INF];
        yield 'array' => [[5]];
    }

    #[DataProvider('provideInvalidTimeouts')]
    public function testAnInvalidTimeoutIsRejected(mixed $timeout): void
    {
        $this->expectException(WrongConfigurationException::class);
        $this->expectExceptionMessage('The "timeout" option must be a number of microseconds');

        Deadline::fromOptions(['timeout' => $timeout]);
    }

    public function testTheCancellationIsRequestedWhenTheDeadlinePasses(): void
    {
        $deadline = Deadline::fromOptions(['timeout' => 10_000]);

        $this->assertFalse($deadline->isExceeded());

        delay(0.05);

        $this->assertTrue($deadline->isExceeded());
        $this->assertTrue($deadline->getCancellation()->isRequested());
    }
}
