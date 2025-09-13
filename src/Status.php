<?php

declare(strict_types=1);

namespace Grpc;

// If grpc extension is not loaded, define the constant STATUS_OK and STATUS_UNIMPLEMENTED
if (!defined('Grpc\STATUS_OK')) {
    define('Grpc\STATUS_OK', 0);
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
}
