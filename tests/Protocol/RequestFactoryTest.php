<?php

declare(strict_types=1);

namespace SwagIndustries\Grpc\Tests\Protocol;

use Grpc\Protocol\Deadline;
use Grpc\Protocol\RequestFactory;
use PHPUnit\Framework\TestCase;

class RequestFactoryTest extends TestCase
{
    public function testRequestsHaveNoTimeLimit(): void
    {
        $request = RequestFactory::create('http://localhost:50051/helloworld.Greeter/SayHello', '');

        // 0 disables these amphp timeouts, which are 10 s by default
        $this->assertSame(0.0, $request->getTransferTimeout());
        $this->assertSame(0.0, $request->getInactivityTimeout());
        $this->assertFalse($request->hasHeader('grpc-timeout'));
    }

    public function testTheDeadlineIsSentInTheGrpcTimeoutHeader(): void
    {
        $deadline = Deadline::fromOptions(['timeout' => 1_500_000]);

        $request = RequestFactory::create('http://localhost:50051/helloworld.Greeter/SayHello', '', [], [], $deadline);

        $this->assertSame('1500000u', $request->getHeader('grpc-timeout'));
        // The deadline is enforced with a cancellation, which also covers the connection
        $this->assertSame(0.0, $request->getTransferTimeout());
    }
}
