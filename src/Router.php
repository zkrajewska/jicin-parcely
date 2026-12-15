<?php

declare(strict_types= 1);

namespace App;

use App\Http\JsonResponse;

/**
 * Decides which code runs for which URL.
 * Example: GET /api/parcels/123 -> the handler registered for '#^/api/parcels/(\d+)$#'.
 */
final class Router
{
    /** @var array<int, array{method: string, pattern: string, handler: callable}> */
    private array $routes = [];

    /**
     * Registers a handler for GET requests whose path matches the regular expression.
     * Parts in (brackets) are passed to the handler, e.g. the parcel ID.
     */
    public function get(string $pattern, callable $handler): void
    {
        $this->routes[]= ['method' => 'GET', 'pattern' => $pattern,'handler'=> $handler];
    }

    /**
     * Finds the first route that matches the request and runs its handler.
     * Answers 404 when nothing matches.
     */
    public function dispatch(string $method, string $path): void
    {
        foreach ($this->routes as $route) {
            if ($route['method'] === $method && preg_match($route['pattern'], $path, $matches)) 
            {
                array_shift($matches); // $matches[0] is the whole path, we only want the (brackets)
                ($route['handler'])(...$matches);
                return;
            }   
        }

        JsonResponse::send(['error' => 'Not found.'], 404);
    }
}