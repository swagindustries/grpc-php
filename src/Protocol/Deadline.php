<?php

declare(strict_types=1);

namespace Grpc\Protocol;

use Amp\ByteStream\StreamException;
use Amp\Cancellation;
use Amp\CancelledException;
use Amp\Http\Client\HttpException;
use Amp\TimeoutCancellation;
use Grpc\Exception\WrongConfigurationException;

/**
 * Deadline of a call, set by the "timeout" call option of Google's API, in microseconds.
 * Without it, a call has no time limit, as in gRPC.
 *
 * The deadline runs from the creation of the call and covers all of it, connection
 * included. When it passes, the call is cancelled. The server receives the timeout
 * in the grpc-timeout header, and abandons the call too.
 *
 * @internal
 */
final class Deadline
{
    /** grpc-timeout values have at most 8 digits. */
    private const MAX_TIMEOUT_VALUE = 99_999_999;

    /** Units of grpc-timeout, from the most precise, in microseconds. */
    private const UNITS = ['u' => 1, 'm' => 1_000, 'S' => 1_000_000, 'M' => 60_000_000, 'H' => 3_600_000_000];

    /** Over 30,000 years: a longer timeout changes nothing, and would overflow. */
    private const MAX_MICROSECONDS = 1_000_000_000_000_000_000;

    private readonly TimeoutCancellation $cancellation;

    /** hrtime() when the deadline passes, in nanoseconds. */
    private readonly int $expiresAt;

    private function __construct(private readonly int $microseconds)
    {
        // Capped at 146 years, so that the sum fits in an int
        $this->expiresAt = hrtime(true) + min($microseconds, intdiv(\PHP_INT_MAX, 2000)) * 1000;
        $this->cancellation = new TimeoutCancellation($microseconds / 1_000_000, 'Deadline Exceeded');
    }

    /**
     * @param array{timeout?: int|float|numeric-string|null} $options options of the call
     *
     * @return self|null null when the call has no deadline
     */
    public static function fromOptions(array $options): ?self
    {
        $timeout = $options['timeout'] ?? null;
        if (null === $timeout) {
            return null;
        }
        if (!is_numeric($timeout) || !is_finite((float) $timeout)) {
            throw new WrongConfigurationException(\sprintf('The "timeout" option must be a number of microseconds, %s given.', \is_scalar($timeout) ? var_export($timeout, true) : get_debug_type($timeout)));
        }

        // A timeout of 0 or less is a deadline that has already passed.
        return new self((int) max(1, min(ceil((float) $timeout), self::MAX_MICROSECONDS)));
    }

    /**
     * Cancelled when the deadline passes.
     */
    public function getCancellation(): Cancellation
    {
        return $this->cancellation;
    }

    /**
     * Tells whether the deadline has passed, even if the cancellation has not been triggered yet:
     * the event loop may process a reset of the stream by the server before the timer of the cancellation.
     */
    public function isExceeded(): bool
    {
        return $this->cancellation->isRequested() || hrtime(true) >= $this->expiresAt;
    }

    /**
     * Tells whether the deadline caused this failure of the call: it has passed, and the call
     * was cancelled, by the client, or failed on the network, as the server resets the stream
     * when the deadline passes.
     */
    public function explains(\Throwable $failure): bool
    {
        return ($failure instanceof CancelledException || $failure instanceof HttpException || $failure instanceof StreamException)
            && $this->isExceeded();
    }

    /**
     * Value of the grpc-timeout header: the timeout, rounded up to the most precise unit that fits in 8 digits.
     */
    public function toHeader(): string
    {
        foreach (self::UNITS as $unit => $microsecondsPerUnit) {
            $value = intdiv($this->microseconds + $microsecondsPerUnit - 1, $microsecondsPerUnit);
            if ($value <= self::MAX_TIMEOUT_VALUE) {
                return $value.$unit;
            }
        }

        // Over 11,000 years: the longest timeout grpc-timeout can carry.
        return self::MAX_TIMEOUT_VALUE.'H';
    }
}
