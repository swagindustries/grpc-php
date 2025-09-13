<?php

declare(strict_types=1);

namespace Grpc;

use Google\Protobuf\Internal\Message;

class ProtobufHelper
{
    public function serialize(Message $message): string
    {
        return $message->serializeToString();
    }
}
