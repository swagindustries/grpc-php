<?php

declare(strict_types=1);

namespace Grpc;

use Google\Protobuf\Internal\Message;
use SwagIndustries\Grpc\Authentication\ChannelCredentials;

/**
 * This client defines same methods as Google implementation
 * so it is supposed to be compatible with the code generation tool.
 */
class Client
{
    public function __construct(private string $hostname, private ChannelCredentials $credentials)
    {
    }

    public function _simpleRequest(
        $method,
        Message $argument,
        callable $deserialize,
        array $metadata = [],
        array $options = [],
    ): UnaryCall {
    }
}
