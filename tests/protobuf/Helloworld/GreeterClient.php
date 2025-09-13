<?php
// GENERATED CODE -- DO NOT EDIT!

namespace Helloworld;

/**
 */
class GreeterClient extends \Grpc\BaseStub {

    /**
     * @param string $hostname hostname
     * @param array $opts channel options
     * @param \Grpc\Channel $channel (optional) re-use channel object
     */
    public function __construct($hostname, $opts, $channel = null) {
        parent::__construct($hostname, $opts, $channel);
    }

    /**
     * Sends a greeting
     * @param \Helloworld\HelloRequest $argument input argument
     * @param array $metadata metadata
     * @param array $options call options
     * @return \Grpc\UnaryCall
     */
    public function SayHello(\Helloworld\HelloRequest $argument,
      $metadata = [], $options = []) {
        return $this->_simpleRequest('/helloworld.Greeter/SayHello',
        $argument,
        ['\Helloworld\HelloReply', 'decode'],
        $metadata, $options);
    }

    /**
     * @param array $metadata metadata
     * @param array $options call options
     * @return \Grpc\BidiStreamingCall
     */
    public function SayHelloBidiStream($metadata = [], $options = []) {
        return $this->_bidiRequest('/helloworld.Greeter/SayHelloBidiStream',
        ['\Helloworld\HelloReply','decode'],
        $metadata, $options);
    }

    /**
     * @param \Helloworld\HelloRequest $argument input argument
     * @param array $metadata metadata
     * @param array $options call options
     * @return \Grpc\ServerStreamingCall
     */
    public function ManyReply(\Helloworld\HelloRequest $argument,
      $metadata = [], $options = []) {
        return $this->_serverStreamRequest('/helloworld.Greeter/ManyReply',
        $argument,
        ['\Helloworld\HelloReply', 'decode'],
        $metadata, $options);
    }

    /**
     * @param array $metadata metadata
     * @param array $options call options
     * @return \Grpc\ClientStreamingCall
     */
    public function ManyGreats($metadata = [], $options = []) {
        return $this->_clientStreamRequest('/helloworld.Greeter/ManyGreats',
        ['\Helloworld\HelloReply','decode'],
        $metadata, $options);
    }

}
