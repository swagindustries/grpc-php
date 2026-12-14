<?php

declare(strict_types=1);

namespace Grpc\Protocol;

use Amp\Http\Client\HttpContent;
use Amp\Http\Client\Request;

/**
 * Builds the HTTP/2 request of a gRPC call.
 */
final class RequestFactory
{
    /**
     * @param array<string, string|list<string>>                  $metadata gRPC metadata, as in Google's API: ['key' => ['value', ...]].
     *                                                                      Values of keys ending in "-bin" are base64-encoded, as the gRPC spec requires.
     * @param array{headers?: array<string, string|list<string>>} $options
     * @param Deadline|null                                       $deadline sent to the server in grpc-timeout. The caller enforces it.
     */
    public static function create(string $url, HttpContent|string $body, array $metadata = [], array $options = [], ?Deadline $deadline = null): Request
    {
        $request = new Request($url, 'POST', $body);
        $request->setProtocolVersions(['2']);

        // A gRPC call, a stream especially, has no time limit, unless it has a deadline. amphp's
        // timeouts (10 s by default) would cut it: the transfer timeout limits the whole call,
        // the inactivity timeout the time between two received chunks.
        $request->setTransferTimeout(0);
        $request->setInactivityTimeout(0);

        if (isset($options['headers'])) {
            $request->setHeaders($options['headers']);
        }

        foreach ($metadata as $key => $values) {
            $key = strtolower((string) $key);
            foreach ((array) $values as $value) {
                $request->addHeader($key, str_ends_with($key, '-bin') ? base64_encode((string) $value) : (string) $value);
            }
        }

        if (null !== $deadline) {
            $request->setHeader('grpc-timeout', $deadline->toHeader());
        }
        $request->setHeader('content-type', 'application/grpc+proto');
        $request->setHeader('te', 'trailers');

        return $request;
    }
}
