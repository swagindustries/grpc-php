<?php

declare(strict_types=1);

namespace Grpc\Protocol;

use Amp\CancelledException;
use Amp\Http\Client\Response;
use Grpc\Exception\UnsupportedFeatureException;
use Grpc\Utils\BitManipulator;

final class GrpcStreamReader
{
    private const GRPC_FRAME_HEADER_LENGTH = 5;

    /**
     * @param class-string  $reply
     * @param Deadline|null $deadline the deadline of the call: when it passes, reading ends without error
     */
    public function __construct(private string $reply, private Response $response, private ?Deadline $deadline = null)
    {
    }

    public function __invoke(): \Generator
    {
        try {
            $data = '';
            while ($content = $this->response->getBody()->read()) {
                $data .= $content;

                yield from $this->unpack($data);
            }
        } catch (CancelledException $exception) {
            // Normal behavior: the call was ended, or its deadline passed
            // see https://github.com/amphp/http-client/issues/364
        } catch (\Throwable $exception) {
            if (!$this->deadline?->explains($exception)) {
                throw $exception;
            }
        }
    }

    public function unpack(string &$data): array
    {
        $replies = [];
        // GRPC headers are 5 bytes, less is useless here
        $dataSize = BitManipulator::frameSize($data);
        if ($dataSize < 5) {
            return [];
        }

        // Compression flag
        if (0 !== BitManipulator::bytesFromTo($data, 0, 1)) {
            throw new UnsupportedFeatureException('GRPC compression is not supported by this library yet.');
        }

        // Getting lenght of grpc message
        $lengthFrame = BitManipulator::bytesFromTo($data, 1, 4);
        $messageLength = 5 + $lengthFrame; // header + data length
        if ($dataSize < $messageLength) {
            // The grpc message is incomplete, no need to continue!
            return [];
        }

        $content = BitManipulator::bytesFromToString($data, 5, $messageLength);

        $reply = new $this->reply();
        $reply->mergeFromString($content);
        $replies[] = $reply;

        $data = substr($data, $messageLength, strlen($data));

        if (strlen($data) > self::GRPC_FRAME_HEADER_LENGTH) {
            return array_merge($replies, $this->unpack($data));
        }

        return $replies;
    }
}
