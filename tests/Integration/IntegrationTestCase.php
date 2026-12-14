<?php

declare(strict_types=1);

namespace SwagIndustries\Grpc\Tests\Integration;

use Amp\TimeoutCancellation;
use Grpc\ChannelCredentials;
use Helloworld\GreeterClient;
use Helloworld\HelloRequest;
use PHPUnit\Framework\TestCase;

use function Amp\async;

/**
 * Base class of the tests that call the Go gRPC server (see tests/grpc-server/main.go
 * for how the request name drives the server's behaviour).
 */
abstract class IntegrationTestCase extends TestCase
{
    /** Seconds a test waits for the server before failing: a call without deadline has no time limit. */
    protected const TIMEOUT = 5;

    protected GrpcTestServer $server;

    protected function setUp(): void
    {
        if (!GrpcTestServer::isGoAvailable()) {
            $this->markTestSkipped('Go is required to run the integration tests: https://go.dev/doc/install');
        }

        $this->server = GrpcTestServer::get();
    }

    /**
     * @param array<string, mixed> $opts
     */
    protected function insecureClient(array $opts = []): GreeterClient
    {
        return new GreeterClient($this->server->insecureAddress, $opts + [
            'credentials' => ChannelCredentials::createInsecure(),
        ]);
    }

    /**
     * @param array<string, mixed> $opts
     */
    protected function tlsClient(array $opts = []): GreeterClient
    {
        return new GreeterClient($this->server->tlsAddress, $opts + [
            'credentials' => ChannelCredentials::createTlsWithFiles($this->server->certificateFile('server.pem')),
        ]);
    }

    /**
     * Client of the server port that requires a client certificate.
     */
    protected function mutualTlsClient(ChannelCredentials $credentials): GreeterClient
    {
        return new GreeterClient($this->server->mutualTlsAddress, ['credentials' => $credentials]);
    }

    protected static function request(string $name): HelloRequest
    {
        return (new HelloRequest())->setName($name);
    }

    /**
     * Runs the operation in a fiber and fails if it does not complete in time.
     *
     * @template T
     *
     * @param \Closure(): T $operation
     *
     * @return T
     */
    protected function withTimeout(\Closure $operation, float $seconds = self::TIMEOUT): mixed
    {
        return async($operation)->await(new TimeoutCancellation($seconds, "The gRPC call did not complete within {$seconds} seconds"));
    }
}
