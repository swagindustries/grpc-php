# GRPC in PHP, by Swag Industries

An honest attempt to make a library that runs GRPC asynchronously.

_This project is currently experimental, it supports only GRPC client and has not been tested in real world._


## Prerequisite

- PHP 8.4
- [protobuf compiler](https://protobuf.dev/installation/#package-manager) (ubuntu: `sudo apt install protobuf-compiler`)
- [protobuf grpc]() (ubuntu: `sudo apt install protobuf-compiler-grpc`)
- The `grpc` PHP extension must **not** be enabled: it defines the same classes (`Grpc\ChannelCredentials`…),
  so Composer refuses to install this library alongside it.

## Installation

Install GRPC php:

```bash
composer require swag-industries/grpc
```

Generate your GRPC library based on the proto file:

```bash
# On macos the path to the PHP plugin may be something like this:
# /opt/homebrew/Cellar/grpc/1.69.0_1/bin/grpc_php_plugin

protoc --proto_path=tests/resources/protos \
  --php_out=tests/protobuf \
   --grpc_out=generate_server:tests/protobuf \
   --plugin=protoc-gen-grpc=/usr/bin/grpc_php_plugin \
    tests/resources/protos/helloworld.proto
```

Enjoy using the client you just generated.
([usage is somehow documented on official documentation](https://grpc.io/docs/languages/php/quickstart/))

## Deadlines

As in gRPC, a call has no time limit: a stream can stay open as long as you need it. To give a call a
deadline, pass the `timeout` call option of Google's API, in microseconds:

```php
[$reply, $status] = $client->SayHello($request, [], ['timeout' => 2_000_000])->wait(); // 2 seconds

if (\Grpc\STATUS_DEADLINE_EXCEEDED === $status->code) {
    // The server did not answer in time
}
```

The deadline runs from the creation of the call. The server receives it too (in the `grpc-timeout` header),
so it can stop working on a call nobody waits for anymore. When the deadline passes, the `read()` generator of
a server or bidirectional stream ends, and the `wait()` of a client stream throws an `Amp\CancelledException`.

## Running the tests

```bash
vendor/bin/phpunit --testsuite unit         # no dependency
vendor/bin/phpunit --testsuite integration  # requires Go >= 1.26
```

The integration tests build and start the gRPC server of `tests/grpc-server` (written in Go), then call it
with this library over plaintext HTTP/2 and over TLS. They are skipped when Go is not installed.

## Note about ALTS

Google has developed its own security transport layer aside of SSL/TLS. GRPC supports ALTS. Which is the name
of the custom transport layer of Google. But GRPC also supports the standard TLS.

No package in PHP can interact with ALTS. This is something extremely custom.

This is why there is currently no plan to support ALTS.

Learn more about [GRPC authentication here](https://grpc.io/docs/guides/auth/).
