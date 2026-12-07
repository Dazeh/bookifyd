<?php

namespace Tests\Fakes;

use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;

/**
 * Stands in for Stripe's HTTP layer: records every API call and answers from
 * canned responses, so tests exercise the real Stripe SDK without the network.
 *
 *   $stripe = FakeStripe::install();
 *   $stripe->on('post', '/v1/customers', ['id' => 'cus_1', 'object' => 'customer']);
 *   ...
 *   $stripe->assertSent('post', '/v1/customers', fn ($params) => $params['email'] === '...');
 */
class FakeStripe implements ClientInterface
{
    /** @var array<int, array{method: string, path: string, params: array}> */
    public array $requests = [];

    /** @var array<int, array{method: string, pattern: string, response: array|callable}> */
    private array $routes = [];

    public static function install(): static
    {
        $fake = new static;
        ApiRequestor::setHttpClient($fake);

        return $fake;
    }

    public static function uninstall(): void
    {
        ApiRequestor::setHttpClient(null);
    }

    /** Answer requests to $path (regex allowed, e.g. '/v1/prices/[^/]+'); later routes win. */
    public function on(string $method, string $path, array|callable $response, int $status = 200): static
    {
        array_unshift($this->routes, ['method' => strtolower($method), 'pattern' => $path, 'response' => $response, 'status' => $status]);

        return $this;
    }

    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
    {
        $path = parse_url($absUrl, PHP_URL_PATH);
        $this->requests[] = ['method' => strtolower($method), 'path' => $path, 'params' => $params];

        foreach ($this->routes as $route) {
            if ($route['method'] === strtolower($method) && preg_match('#^'.$route['pattern'].'$#', $path, $matches)) {
                $body = is_callable($route['response']) ? ($route['response'])($params, $matches) : $route['response'];

                return [json_encode($body), $route['status'], []];
            }
        }

        throw new \RuntimeException("Unexpected Stripe request: $method $path");
    }

    /** @return array<int, array> params of matching requests */
    public function sent(string $method, string $path): array
    {
        return collect($this->requests)
            ->filter(fn ($r) => $r['method'] === strtolower($method) && preg_match('#^'.$path.'$#', $r['path']))
            ->pluck('params')->values()->all();
    }
}
