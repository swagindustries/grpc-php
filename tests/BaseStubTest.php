<?php

declare(strict_types=1);

namespace SwagIndustries\Grpc\Tests;

use Grpc\Exception\WrongConfigurationException;
use Helloworld\GreeterClient;
use PHPUnit\Framework\TestCase;

class BaseStubTest extends TestCase
{
    public function testCredentialsAreRequired(): void
    {
        $this->expectException(WrongConfigurationException::class);
        $this->expectExceptionMessage('The "credentials" option is required');

        new GreeterClient('localhost:50051', []);
    }

    public function testCredentialsMustBeChannelCredentials(): void
    {
        $this->expectException(WrongConfigurationException::class);

        new GreeterClient('localhost:50051', ['credentials' => 'insecure']);
    }
}
