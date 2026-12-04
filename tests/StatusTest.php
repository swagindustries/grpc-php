<?php

declare(strict_types=1);

namespace SwagIndustries\Grpc\Tests;

use Amp\Future;
use Amp\Http\Client\Request;
use Amp\Http\Client\Response;
use Amp\Http\Client\Trailers;
use Grpc\Status;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class StatusTest extends TestCase
{
    public function testStatusIsReadFromTheTrailers(): void
    {
        $response = self::response(200, [], ['grpc-status' => '9', 'grpc-message' => 'not%20ready']);

        $status = Status::fromResponse($response);

        $this->assertSame(9, $status->code);
        $this->assertSame('not ready', $status->details);
    }

    public function testStatusIsReadFromTheHeadersOfATrailersOnlyResponse(): void
    {
        $response = self::response(200, ['grpc-status' => '12', 'grpc-message' => 'unknown method']);

        $status = Status::fromResponse($response);

        $this->assertSame(\Grpc\STATUS_UNIMPLEMENTED, $status->code);
        $this->assertSame('unknown method', $status->details);
    }

    #[DataProvider('httpStatuses')]
    public function testHttpStatusIsMappedWhenThereIsNoGrpcStatus(int $httpStatus, int $grpcCode): void
    {
        $this->assertSame($grpcCode, Status::fromResponse(self::response($httpStatus))->code);
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function httpStatuses(): iterable
    {
        yield '400 → INTERNAL' => [400, 13];
        yield '401 → UNAUTHENTICATED' => [401, 16];
        yield '403 → PERMISSION_DENIED' => [403, 7];
        yield '404 → UNIMPLEMENTED' => [404, 12];
        yield '429 → UNAVAILABLE' => [429, 14];
        yield '503 → UNAVAILABLE' => [503, 14];
        yield '200 without grpc-status → UNKNOWN' => [200, 2];
        yield '500 → UNKNOWN' => [500, 2];
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, string> $trailers
     */
    private static function response(int $status, array $headers = [], array $trailers = []): Response
    {
        return new Response('2', $status, null, $headers, '', new Request('http://localhost/'), Future::complete(new Trailers($trailers)));
    }
}
