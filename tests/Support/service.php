<?php

declare(strict_types=1);

/**
 * Router of `php -S` for TwoServicesTest: one script, two roles. With
 * `DOWNSTREAM` set it calls that service through a real Guzzle client,
 * without it the service answers with what it received.
 */

use GuzzleHttp\Client;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Request;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Rasuvaeff\Context\Context;
use Rasuvaeff\Context\Http\ContextClient;
use Rasuvaeff\Context\Http\ContextMiddleware;
use Rasuvaeff\Context\Http\CorrelationId;
use Rasuvaeff\Context\Http\Tests\Support\TenantId;
use Rasuvaeff\Context\WireCodec;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$downstream = (string) getenv('DOWNSTREAM');
$codec = new WireCodec(['tenant' => TenantId::class]);

$handler = new readonly class ($downstream, $codec) implements RequestHandlerInterface {
    public function __construct(private string $downstream, private WireCodec $codec) {}

    #[\Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $context = $request->getAttribute(Context::class);
        \assert($context instanceof Context);

        if ($this->downstream === '') {
            if ($request->getUri()->getPath() === '/slow') {
                $context->sleep(20.0);
            }

            return new Response(200, [], json_encode([
                'remainingMs' => $context->remainingMs(),
                'correlationId' => $context->value(CorrelationId::class)?->value,
                'tenant' => $context->value(TenantId::class)?->value,
            ], \JSON_THROW_ON_ERROR));
        }

        usleep(200_000);
        $client = new ContextClient(new Client(), 'X-Request-Timeout-Ms', 'X-Correlation-ID', $this->codec);

        return $client->send(new Request('GET', $this->downstream . $request->getUri()->getPath()), $context);
    }
};

$middleware = new ContextMiddleware(
    timeout: $downstream === '' ? 30.0 : 1.5,
    deadlineHeader: 'X-Request-Timeout-Ms',
    responseFactory: new Psr17Factory(),
    wireCodec: $codec,
);
$response = $middleware->process(new ServerRequest('GET', (string) $_SERVER['REQUEST_URI'], getallheaders()), $handler);

http_response_code($response->getStatusCode());
echo $response->getBody();
