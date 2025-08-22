<?php
/**
 * BlackNet v2 - Middleware Manager
 *
 * Manages middleware execution pipeline
 */

namespace BlackNet\Middleware;

use BlackNet\Routing\Route;
use Exception;

class MiddlewareManager
{
    /** @var array */
    private array $middleware = [];

    /**
     * Register middleware
     */
    public function register(string $name, string $class): void
    {
        $this->middleware[$name] = $class;
    }

    /**
     * Handle middleware pipeline
     */
    public function handle(Route $route, callable $next)
    {
        $middleware = $route->getMiddleware();

        if (empty($middleware)) {
            return $next();
        }

        // Create middleware pipeline
        $pipeline = $this->createPipeline($middleware, $next);

        return $pipeline();
    }

    /**
     * Create middleware pipeline
     */
    private function createPipeline(array $middleware, callable $next): callable
    {
        // Reverse middleware for proper execution order
        $middleware = array_reverse($middleware);

        foreach ($middleware as $middlewareName) {
            $next = function () use ($middlewareName, $next) {
                return $this->executeMiddleware($middlewareName, $next);
            };
        }

        return $next;
    }

    /**
     * Execute middleware
     */
    private function executeMiddleware(string $middlewareName, callable $next)
    {
        // Parse middleware name and parameters
        [$name, $params] = $this->parseMiddleware($middlewareName);

        if (!isset($this->middleware[$name])) {
            throw new Exception("Middleware {$name} not registered");
        }

        $class = $this->middleware[$name];

        if (!class_exists($class)) {
            throw new Exception("Middleware class {$class} not found");
        }

        $middleware = new $class();

        if (!method_exists($middleware, 'handle')) {
            throw new Exception("Middleware {$class} must have handle method");
        }

        return $middleware->handle($next, ...$params);
    }

    /**
     * Parse middleware string
     */
    private function parseMiddleware(string $middleware): array
    {
        if (strpos($middleware, ':') === false) {
            return [$middleware, []];
        }

        [$name, $paramString] = explode(':', $middleware, 2);
        $params = explode(',', $paramString);

        return [$name, $params];
    }

    /**
     * Get registered middleware
     */
    public function getRegisteredMiddleware(): array
    {
        return $this->middleware;
    }

    /**
     * Check if middleware is registered
     */
    public function isRegistered(string $name): bool
    {
        return isset($this->middleware[$name]);
    }
}