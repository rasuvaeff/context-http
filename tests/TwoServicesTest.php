<?php

declare(strict_types=1);

namespace Rasuvaeff\Context\Http\Tests;

use GuzzleHttp\Client;
use Testo\Assert;
use Testo\Codecov\CoversNothing;
use Testo\Lifecycle\AfterTest;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

/**
 * The whole chain over real sockets: ContextMiddleware → ContextClient with a
 * real Guzzle → ContextMiddleware of a second process. The other tests give
 * the client a recording double, which accepts any options.
 */
#[Test]
#[CoversNothing]
final class TwoServicesTest
{
    /** @var list<resource> */
    private array $servers = [];

    private string $upstream = '';

    #[BeforeTest]
    public function setUp(): void
    {
        $downstream = $this->serve('');
        $this->upstream = $this->serve($downstream);
    }

    #[AfterTest]
    public function tearDown(): void
    {
        foreach ($this->servers as $server) {
            proc_terminate($server);
            proc_close($server);
        }
        $this->servers = [];
    }

    public function theBudgetAndTheValuesReachTheSecondService(): void
    {
        $response = (new Client())->request('GET', $this->upstream . '/fast', [
            'headers' => ['X-Correlation-ID' => 'req-42', 'baggage' => 'tenant=acme'],
        ]);

        Assert::same($response->getStatusCode(), 200);
        $received = json_decode((string) $response->getBody(), associative: true, flags: \JSON_THROW_ON_ERROR);
        Assert::same($received['correlationId'], 'req-42');
        Assert::same($received['tenant'], 'acme');
        // 1500 ms minus the 200 ms the first service spent before the call.
        Assert::true($received['remainingMs'] > 0);
        Assert::true($received['remainingMs'] <= 1_300);
    }

    public function aSlowSecondServiceEndsWithTheBudgetOfTheFirst(): void
    {
        $started = hrtime(as_number: true);

        $response = (new Client())->request('GET', $this->upstream . '/slow', ['http_errors' => false]);

        $elapsed = hrtime(as_number: true) - $started;
        Assert::same($response->getStatusCode(), 504);
        Assert::true($elapsed >= 1_200_000_000);
        Assert::true($elapsed < 10_000_000_000);
    }

    private function serve(string $downstream): string
    {
        $address = $this->freeAddress();
        $server = proc_open(
            [\PHP_BINARY, '-S', $address, __DIR__ . '/Support/service.php'],
            [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']],
            $pipes,
            env_vars: ['DOWNSTREAM' => $downstream] + getenv(),
        );
        if (!\is_resource($server)) {
            throw new \RuntimeException('Cannot start a service');
        }
        $this->servers[] = $server;

        $deadline = hrtime(as_number: true) + 10_000_000_000;
        while (hrtime(as_number: true) < $deadline) {
            $connection = @stream_socket_client('tcp://' . $address, timeout: 0.2);
            if ($connection !== false) {
                fclose($connection);

                return 'http://' . $address;
            }
            usleep(20_000);
        }

        throw new \RuntimeException('A service did not start');
    }

    private function freeAddress(): string
    {
        $probe = stream_socket_server('tcp://127.0.0.1:0');
        if ($probe === false) {
            throw new \RuntimeException('No free port');
        }
        $address = (string) stream_socket_get_name($probe, remote: false);
        fclose($probe);

        return $address;
    }
}
