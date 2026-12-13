<?php

declare(strict_types= 1);

namespace App;

use App\Http\JsonResponse;

final class Router
{
    private array $routes = [];

    public function get(string $pattern, callable $handler): void
    {
        $this->routes[]= ['method' => 'GET', 'pattern' => $pattern,'handler'=> $handler];
    }

    public function dispatch(string $method, string $path): void
    {
        foreach ($this->routes as $route) {
            if ($route['method'] === $method && preg_match($route['pattern'], $path, $matches)) 
            {
                array_shift($matches);
                ($route['handler'])(...$matches);
                return;
            }   
        }

        JsonResponse::send(['error' => 'Not found.'], 404);
    }
}