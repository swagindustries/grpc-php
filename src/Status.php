<?php

declare(strict_types=1);

namespace Grpc;

use Amp\Http\Client\Response;

// If grpc extension is not loaded, define the status constants this library uses
if (!defined('Grpc\STATUS_OK')) {
    define('Grpc\STATUS_OK', 0);
    define('Grpc\STATUS_DEADLINE_EXCEEDED', 4);
    define('Grpc\STATUS_UNIMPLEMENTED', 12);
}

class Status
{
    public function __construct(public readonly int $code, public readonly string $details)
    {
    }

    public static function status(int $code, string $details): Status
    {
        return new self($code, $details);
    }

    public static function ok(): Status
    {
        return Status::status(\Grpc\STATUS_OK, 'OK');
    }

    public static function unimplemented(): Status
    {
        return Status::status(\Grpc\STATUS_UNIMPLEMENTED, 'UNIMPLEMENTED');
    }

    /**
     * Status of a call cancelled by the client because its deadline passed.
     */
    public static function deadlineExceeded(): Status
    {
        return Status::status(\Grpc\STATUS_DEADLINE_EXCEEDED, 'Deadline Exceeded');
    }

    /**
     * Reads the gRPC status of a response whose body has been fully read.
     *
     * The status is in the trailers, or in the headers when the server answered
     * without any message ("trailers-only" response). Without it, the HTTP status
     * is mapped as the gRPC specification says (doc/http-grpc-status-mapping.md).
     */
    public static function fromResponse(Response $response): Status
    {
        foreach ([$response->getTrailers()->await(), $response] as $headers) {
            $code = $headers->getHeader('grpc-status');
            if (null !== $code) {
                return new self((int) $code, rawurldecode($headers->getHeader('grpc-message') ?? ''));
            }
        }

        $code = match ($response->getStatus()) {
            400 => 13, // INTERNAL
            401 => 16, // UNAUTHENTICATED
            403 => 7, // PERMISSION_DENIED
            404 => \Grpc\STATUS_UNIMPLEMENTED,
            429, 502, 503, 504 => 14, // UNAVAILABLE
            default => 2, // UNKNOWN
        };

        return new self($code, \sprintf('No gRPC status received (HTTP %d %s)', $response->getStatus(), $response->getReason()));
    }
}
