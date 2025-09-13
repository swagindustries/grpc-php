<?php
// GENERATED CODE -- DO NOT EDIT!

namespace Helloworld;

/**
 */
class GreeterStub {

    /**
     * Sends a greeting
     * @param \Helloworld\HelloRequest $request client request
     * @param \Grpc\ServerContext $context server request context
     * @return \Helloworld\HelloReply for response data, null if if error occured
     *     initial metadata (if any) and status (if not ok) should be set to $context
     */
    public function SayHello(
        \Helloworld\HelloRequest $request,
        \Grpc\ServerContext $context
    ): ?\Helloworld\HelloReply {
        $context->setStatus(\Grpc\Status::unimplemented());
        return null;
    }

    /**
     * @param \Grpc\ServerCallReader $reader read client request data of \Helloworld\HelloRequest
     * @param \Grpc\ServerCallWriter $writer write response data of \Helloworld\HelloReply
     * @param \Grpc\ServerContext $context server request context
     * @return void
     */
    public function SayHelloBidiStream(
        \Grpc\ServerCallReader $reader,
        \Grpc\ServerCallWriter $writer,
        \Grpc\ServerContext $context
    ): void {
        $context->setStatus(\Grpc\Status::unimplemented());
        $writer->finish();
    }

    /**
     * @param \Helloworld\HelloRequest $request client request
     * @param \Grpc\ServerCallWriter $writer write response data of \Helloworld\HelloReply
     * @param \Grpc\ServerContext $context server request context
     * @return void
     */
    public function ManyReply(
        \Helloworld\HelloRequest $request,
        \Grpc\ServerCallWriter $writer,
        \Grpc\ServerContext $context
    ): void {
        $context->setStatus(\Grpc\Status::unimplemented());
        $writer->finish();
    }

    /**
     * @param \Grpc\ServerCallReader $reader read client request data of \Helloworld\HelloRequest
     * @param \Grpc\ServerContext $context server request context
     * @return \Helloworld\HelloReply for response data, null if if error occured
     *     initial metadata (if any) and status (if not ok) should be set to $context
     */
    public function ManyGreats(
        \Grpc\ServerCallReader $reader,
        \Grpc\ServerContext $context
    ): ?\Helloworld\HelloReply {
        $context->setStatus(\Grpc\Status::unimplemented());
        return null;
    }

    /**
     * Get the method descriptors of the service for server registration
     *
     * @return array of \Grpc\MethodDescriptor for the service methods
     */
    public final function getMethodDescriptors(): array
    {
        return [
            '/helloworld.Greeter/SayHello' => new \Grpc\MethodDescriptor(
                $this,
                'SayHello',
                '\Helloworld\HelloRequest',
                \Grpc\MethodDescriptor::UNARY_CALL
            ),
            '/helloworld.Greeter/SayHelloBidiStream' => new \Grpc\MethodDescriptor(
                $this,
                'SayHelloBidiStream',
                '\Helloworld\HelloRequest',
                \Grpc\MethodDescriptor::BIDI_STREAMING_CALL
            ),
            '/helloworld.Greeter/ManyReply' => new \Grpc\MethodDescriptor(
                $this,
                'ManyReply',
                '\Helloworld\HelloRequest',
                \Grpc\MethodDescriptor::SERVER_STREAMING_CALL
            ),
            '/helloworld.Greeter/ManyGreats' => new \Grpc\MethodDescriptor(
                $this,
                'ManyGreats',
                '\Helloworld\HelloRequest',
                \Grpc\MethodDescriptor::CLIENT_STREAMING_CALL
            ),
        ];
    }

}
