<?php

declare(strict_types=1);

namespace Grpc;

use Amp\ByteStream\ReadableIterableStream;
use Amp\Http\Client\Connection\DefaultConnectionFactory;
use Amp\Http\Client\Connection\UnlimitedConnectionPool;
use Amp\Http\Client\DelegateHttpClient;
use Amp\Http\Client\HttpClientBuilder;
use Amp\Http\Client\Interceptor\ModifyRequest;
use Amp\Http\Client\Request;
use Amp\Http\Client\StreamedContent;
use Amp\Pipeline\Queue;
use Amp\Socket\ConnectContext;
use Google\Protobuf\Internal\Message;
use Grpc\Security\ChannelCredentials;

use function Amp\async;

class BaseStub
{
    private DelegateHttpClient $httpClient;
    private string $hostname;
    private ChannelCredentials $credentials;

    /**
     * @param string $hostname Example: "localhost:50052"
     * @param array  $opts     Supported options are: "httpClient"
     */
    public function __construct(string $hostname, array $opts = [] /* , \Grpc\Channel $channel = null */)
    {
        $this->hostname = $hostname;
        if (!empty($opts['httpClient'])) {
            if (!($opts['httpClient'] instanceof DelegateHttpClient)) {
                throw new \InvalidArgumentException('parameter use must be instanceof Grpc/Client');
            }

            $this->httpClient = $opts['httpClient'];
        } else {
            $builder = (new HttpClientBuilder())
                ->interceptNetwork(
                    new ModifyRequest(static function (Request $request) {
                        $request->setInactivityTimeout(500);
                        $request->setTransferTimeout(500);

                        return $request;
                    })
                );

            if (isset($opts['credentials'])) {
                $this->credentials = $opts['credentials'];
                if ($this->credentials->isSecured) {
                    $connectionContext = (new ConnectContext())->withTlsContext($this->credentials->buildClientTlsContext());
                    $builder = $builder->usingPool(
                        new UnlimitedConnectionPool(new DefaultConnectionFactory(null, $connectionContext))
                    );
                }
            }

            $this->httpClient = $builder->build();
        }
    }

    protected function _simpleRequest(
        string $path,
        Message $argument,
        $deserialize,
        array $metadata = [],
        array $options = [],
    ): UnaryCall {
        $payload = $argument->serializeToString();
        $payload = pack('CN', 0, strlen($payload)).$payload;
        $request = new Request(
            $this->url($path),
            'POST',
            $payload
        );
        $request->setProtocolVersions(['2']);

        if (isset($options['headers'])) {
            $request->setHeaders($options['headers']);
        }
        $request->addHeader('Content-Type', 'application/grpc+proto');
        $request->addHeader('TE', 'trailers');
        //        $request->setInactivityTimeout(500);
        //        $request->setTransferTimeout(500);

        [$className, $deserializeFunc] = $deserialize;

        return new UnaryCall(async(fn () => $this->httpClient->request($request)), $className);
    }

    protected function _bidiRequest(
        $path, // ex '/helloworld.Greeter/SayHelloBidiStream'
        $reply, // example ['\Helloworld\HelloReply','decode']
        $metadata,
        $options,
    ): BidiStreamingCall {
        //        $queue = new Queue();
        //
        //        $request = new Request(
        //            $this->url($path),
        //            'POST',
        //            StreamedContent::fromStream(new ReadableIterableStream($queue->iterate()))
        //        );
        //        $request->setProtocolVersions(['2']);
        //
        //        if (isset($options['headers'])) {
        //            $request->setHeaders($options['headers']);
        //        }
        //        $request->addHeader('Content-Type', 'application/grpc+proto');
        //        $request->addHeader('TE', 'trailers');
        //
        //        $response = $this->httpClient->request($request);

        //        return new BidiStreamingCall($queue, $response->getBody());
        return new BidiStreamingCall($reply, $this->httpClient, $this->url($path));
    }

    protected function _serverStreamRequest(
        $path,
        Message $argument,
        $reply,
    ): ServerStreamingCall {
        return new ServerStreamingCall($this->httpClient, $this->url($path), $argument, $reply);
    }

    protected function _clientStreamRequest(string $path, array $reply, $metadata, $options): ClientStreamingCall
    {
        return new ClientStreamingCall(
            $this->httpClient,
            $this->url($path),
            $reply
        );
    }

    private function url(string $path): string
    {
        if ($this->credentials->isSecured) {
            return 'https://'.$this->hostname.$path;
        }

        return 'http://'.$this->hostname.$path;
    }
}
