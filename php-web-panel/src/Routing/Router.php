<?php
/**
 * BlackNet v2 - Router
 *
 * HTTP request routing with middleware support
 */

namespace BlackNet\Routing;

use BlackNet\Middleware\MiddlewareManager;
use Exception;

class Router
{
    /** @var array */
    private array $routes = [];

    /** @var array */
    private array $groupStack = [];

    /** @var MiddlewareManager */
    private MiddlewareManager $middleware;

    /**
     * Router constructor
     */
    public function __construct(MiddlewareManager $middleware)
    {
        $this->middleware = $middleware;
    }

    /**
     * Add GET route
     */
    public function get(string $path, $handler): Route
    {
        return $this->addRoute('GET', $path, $handler);
    }

    /**
     * Add POST route
     */
    public function post(string $path, $handler): Route
    {
        return $this->addRoute('POST', $path, $handler);
    }

    /**
     * Add PUT route
     */
    public function put(string $path, $handler): Route
    {
        return $this->addRoute('PUT', $path, $handler);
    }

    /**
     * Add PATCH route
     */
    public function patch(string $path, $handler): Route
    {
        return $this->addRoute('PATCH', $path, $handler);
    }

    /**
     * Add DELETE route
     */
    public function delete(string $path, $handler): Route
    {
        return $this->addRoute('DELETE', $path, $handler);
    }

    /**
     * Add route for any method
     */
    public function any(string $path, $handler): Route
    {
        return $this->addRoute(['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], $path, $handler);
    }

    /**
     * Create route group
     */
    public function group(array $attributes, callable $callback): void
    {
        $this->groupStack[] = $attributes;
        $callback($this);
        array_pop($this->groupStack);
    }

    /**
     * Add route
     */
    private function addRoute($methods, string $path, $handler): Route
    {
        $methods = (array) $methods;
        $path = $this->prefixPath($path);

        $route = new Route($methods, $path, $handler);
        $route->setMiddleware($this->getMiddlewareFromGroup());

        $this->routes[] = $route;

        return $route;
    }

    /**
     * Prefix path with group prefix
     */
    private function prefixPath(string $path): string
    {
        $prefix = '';
        foreach ($this->groupStack as $group) {
            if (isset($group['prefix'])) {
                $prefix .= '/' . trim($group['prefix'], '/');
            }
        }

        return $prefix . $path;
    }

    /**
     * Get middleware from current group
     */
    private function getMiddlewareFromGroup(): array
    {
        $middleware = [];
        foreach ($this->groupStack as $group) {
            if (isset($group['middleware'])) {
                $middleware = array_merge($middleware, (array) $group['middleware']);
            }
        }
        return $middleware;
    }

    /**
     * Dispatch request
     */
    public function dispatch(string $method, string $path)
    {
        $route = $this->findRoute($method, $path);

        if (!$route) {
            return $this->handleNotFound();
        }

        // Apply middleware
        $response = $this->middleware->handle($route, function () use ($route, $path) {
            return $this->handleRoute($route, $path);
        });

        return $response;
    }

    /**
     * Find matching route
     */
    private function findRoute(string $method, string $path): ?Route
    {
        foreach ($this->routes as $route) {
            if (in_array($method, $route->getMethods()) && $route->matches($path)) {
                return $route;
            }
        }

        return null;
    }

    /**
     * Handle matched route
     */
    private function handleRoute(Route $route, string $path)
    {
        try {
            $params = $route->getParameters($path);
            $handler = $route->getHandler();

            // Handle different handler types
            if (is_array($handler) && count($handler) === 2) {
                // Controller method
                [$controller, $method] = $handler;
                return $this->handleController($controller, $method, $params);
            } elseif (is_callable($handler)) {
                // Closure or function
                return $handler(...array_values($params));
            } elseif (is_string($handler)) {
                // Function name
                return $handler(...array_values($params));
            } else {
                throw new Exception('Invalid route handler');
            }

        } catch (Exception $e) {
            return $this->handleError($e);
        }
    }

    /**
     * Handle controller method
     */
    private function handleController(string $controllerClass, string $method, array $params)
    {
        if (!class_exists($controllerClass)) {
            throw new Exception("Controller class {$controllerClass} not found");
        }

        $controller = new $controllerClass();

        if (!method_exists($controller, $method)) {
            throw new Exception("Method {$method} not found in controller {$controllerClass}");
        }

        return $controller->$method(...array_values($params));
    }

    /**
     * Handle 404 Not Found
     */
    private function handleNotFound()
    {
        http_response_code(404);
        return [
            'error' => 'Not Found',
            'message' => 'The requested resource was not found',
            'status' => 404
        ];
    }

    /**
     * Handle error
     */
    private function handleError(Exception $e)
    {
        http_response_code(500);
        return [
            'error' => 'Internal Server Error',
            'message' => 'An error occurred while processing your request',
            'status' => 500
        ];
    }

    /**
     * Get all routes
     */
    public function getRoutes(): array
    {
        return $this->routes;
    }

    /**
     * Get routes by method
     */
    public function getRoutesByMethod(string $method): array
    {
        return array_filter($this->routes, function ($route) use ($method) {
            return in_array($method, $route->getMethods());
        });
    }

    /**
     * Generate URL for named route
     */
    public function generateUrl(string $name, array $params = []): string
    {
        // This would be implemented with named routes
        return '/' . $name;
    }

    /**
     * Get route statistics
     */
    public function getStats(): array
    {
        $stats = [
            'total_routes' => count($this->routes),
            'routes_by_method' => []
        ];

        foreach (['GET', 'POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
            $stats['routes_by_method'][$method] = count($this->getRoutesByMethod($method));
        }

        return $stats;
    }
}