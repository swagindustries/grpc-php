<?php

declare(strict_types=1);

namespace SwagIndustries\Grpc\Tests\Integration;

use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

/**
 * Builds and runs the Go gRPC server of tests/grpc-server, once per PHPUnit process.
 *
 * The server is started on first use and stopped when PHP shuts down. It also
 * exits by itself when its stdin closes, so a crashed test run leaves no process behind.
 */
final class GrpcTestServer
{
    /** Seconds allowed to `go build`, which downloads the Go modules on the first run. */
    private const BUILD_TIMEOUT = 300;
    /** Seconds allowed to the server to print its addresses. */
    private const START_TIMEOUT = 10;

    private static ?self $instance = null;

    private function __construct(
        private Process $process,
        private string $logPath,
        public readonly string $insecureAddress,
        public readonly string $tlsAddress,
        public readonly string $mutualTlsAddress,
        private string $certificateDir,
    ) {
    }

    /**
     * Path of a certificate or key written by the server: server.pem, client.pem, client.key,
     * untrusted-client.pem or untrusted-client.key (see tests/grpc-server/main.go).
     */
    public function certificateFile(string $name): string
    {
        return $this->certificateDir.'/'.$name;
    }

    public static function isGoAvailable(): bool
    {
        return null !== (new ExecutableFinder())->find('go');
    }

    public static function get(): self
    {
        return self::$instance ??= self::start();
    }

    private static function start(): self
    {
        $varDir = \dirname(__DIR__, 2).'/var';
        $certificateDir = $varDir.'/grpc-test-server-certs';
        if (!is_dir($certificateDir) && !mkdir($certificateDir, 0o777, true) && !is_dir($certificateDir)) {
            throw new \RuntimeException("Cannot create the directory {$certificateDir}");
        }

        $binary = $varDir.'/grpc-test-server';

        self::build($binary);

        $process = new Process([$binary, '-cert-dir', $certificateDir]);
        // Without input, Process closes the server's stdin at once, which stops it:
        // an open InputStream keeps it running until the process is stopped.
        $process->setInput(new InputStream());
        $process->setTimeout(self::START_TIMEOUT);
        $process->start();

        $stdout = '';
        try {
            $process->waitUntil(static function (string $type, string $output) use (&$stdout): bool {
                if (Process::OUT === $type) {
                    $stdout .= $output;
                }

                return str_contains($stdout, "\n");
            });
        } catch (ProcessTimedOutException) {
            // waitUntil() has stopped the process; reported below.
        }
        // The server runs for the whole test run, not START_TIMEOUT seconds.
        $process->setTimeout(null);

        $addresses = json_decode(strstr($stdout, "\n", true) ?: 'null', true);
        if (!\is_array($addresses) || !isset($addresses['insecure'], $addresses['tls'], $addresses['mtls'])) {
            $process->stop(0);

            throw new \RuntimeException(\sprintf("The gRPC test server did not print its addresses within %d seconds.\nOutput: %s\nError output: %s", self::START_TIMEOUT, $process->getOutput(), $process->getErrorOutput()));
        }

        $server = new self($process, $varDir.'/grpc-test-server.log', $addresses['insecure'], $addresses['tls'], $addresses['mtls'], $certificateDir);
        register_shutdown_function($server->stop(...));

        return $server;
    }

    private static function build(string $binary): void
    {
        $go = (new ExecutableFinder())->find('go') ?? throw new \RuntimeException('Go is required to build the gRPC test server.');

        // Throws a ProcessFailedException holding the compiler output when the build fails.
        (new Process([$go, 'build', '-o', $binary, '.'], \dirname(__DIR__).'/grpc-server', timeout: self::BUILD_TIMEOUT))
            ->mustRun();
    }

    public function stop(): void
    {
        // SIGTERM, which the server handles, then SIGKILL if it is still running after 2 seconds.
        $this->process->stop(2);
        file_put_contents($this->logPath, $this->process->getErrorOutput());

        self::$instance = null;
    }
}
