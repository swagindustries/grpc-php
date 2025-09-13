<?php

declare(strict_types=1);

namespace SwagIndustries\Grpc\Tests;

use Amp\Http\Client\Request;
use Amp\Http\Client\Response;
use Grpc\Protocol\GrpcStreamReader;
use Helloworld\HelloReply;
use PHPUnit\Framework\TestCase;

class GrpcStreamReaderTest extends TestCase
{
    public function testItReadRepliesFromInputData()
    {
        // 2 messages GRPC (HelloReply)
        $frames = pack('c*',
            // Compression header
            0x0,
            // length
            0x0, 0x0, 0x0, 0x0E,
            // content
            0x0A, 0x0C, 0x48, 0x65, 0x6C, 0x6C, 0x6F, 0x20, 0x4D, 0x61, 0x78, 0x69, 0x6D, 0x65,
            // Compression header
            0x0,
            // length
            0x0, 0x0, 0x0, 0x11,
            // content
            0x0A, 0x0F, 0x41, 0x6E, 0x64, 0x20, 0x79, 0x6F, 0x6C, 0x6F, 0x20, 0x4D, 0x61, 0x78, 0x69, 0x6D, 0x65
        );

        $streamReader = new GrpcStreamReader(
            '\Helloworld\HelloReply',
            new Response('2', 200, null, [], $frames, new Request('fake-request', 'GET'))
        );

        $replies = [];
        foreach ($streamReader() as $reply) {
            $replies[] = $reply;
            $this->assertInstanceOf(HelloReply::class, $reply);
        }

        $this->assertCount(2, $replies);
        $this->assertEquals('Hello Maxime', $replies[0]->getMessage());
        $this->assertEquals('And yolo Maxime', $replies[1]->getMessage());
    }
}
