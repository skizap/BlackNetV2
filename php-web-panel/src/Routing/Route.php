<?php
/**
 * BlackNet v2 - Route
 *
 * Represents an individual route with pattern matching
 */

namespace BlackNet\Routing;

class Route
{
    /** @var array */
    private array $methods;

    /** @var string */
    private string $path;

    /** @var mixed */
    private $handler;

    /** @var array */
    private array $middleware = [];

    /** @var array */
    private array $parameters = [];

    /** @var string */
    private string $regex;

    /**
     * Route constructor
     */
    public function __construct(array $methods, string $path, $handler)
    {
        $this->methods = $methods;
        $this->path = $path;
        $this->handler = $handler;
        $this->regex = $this->convertToRegex($path);
    }

    /**
     * Get HTTP methods
     */
    public function getMethods(): array
    {
        return $this->methods;
    }

    /**
     * Get path
     */
    public function getPath(): string
    {
        return $this->path;
    }

    /**
     * Get handler
     */
    public function getHandler()
    {
        return $this->handler;
    }

    /**
     * Get middleware
     */
    public function getMiddleware(): array
    {
        return $this->middleware;
    }

    /**
     * Set middleware
     */
    public function setMiddleware(array $middleware): void
    {
        $this->middleware = $middleware;
    }

    /**
     * Add middleware
     */
    public function middleware($middleware): self
    {
        $this->middleware = array_merge($this->middleware, (array) $middleware);
        return $this;
    }

    /**
     * Check if route matches path
     */
    public function matches(string $path): bool
    {
        return preg_match($this->regex, $path, $this->parameters) === 1;
    }

    /**
     * Get route parameters
     */
    public function getParameters(string $path): array
    {
        if (preg_match($this->regex, $path, $matches)) {
            // Remove the full match (index 0)
            array_shift($matches);
            return $matches;
        }

        return [];
    }

    /**
     * Convert path to regex pattern
     */
    private function convertToRegex(string $path): string
    {
        // Escape special regex characters except { }
        $pattern = preg_quote($path, '/');

        // Replace {parameter} with named capture group
        $pattern = preg_replace('/\\\{([^}]+)\\\}/', '(?P<$1>[^/]+)', $pattern);

        // Replace {parameter:pattern} with custom pattern
        $pattern = preg_replace_callback(
            '/\\\{([^}:]+):([^}]+)\\\}/',
            function ($matches) {
                return '(?P<' . $matches[1] . '>' . $matches[2] . ')';
            },
            $pattern
        );

        return '/^' . $pattern . '$/';
    }

    /**
     * Get route name (if set)
     */
    public function getName(): ?string
    {
        return $this->name ?? null;
    }

    /**
     * Set route name
     */
    public function name(string $name): self
    {
        $this->name = $name;
        return $this;
    }

    /**
     * Get route info
     */
    public function getInfo(): array
    {
        return [
            'methods' => $this->methods,
            'path' => $this->path,
            'handler' => is_array($this->handler) ?
                $this->handler[0] . '::' . $this->handler[1] :
                (string) $this->handler,
            'middleware' => $this->middleware,
            'name' => $this->getName(),
            'regex' => $this->regex
        ];
    }

    /**
     * Check if route has specific middleware
     */
    public function hasMiddleware(string $middleware): bool
    {
        return in_array($middleware, $this->middleware);
    }

    /**
     * Get middleware by type
     */
    public function getMiddlewareByType(string $type): array
    {
        return array_filter($this->middleware, function ($middleware) use ($type) {
            return str_starts_with($middleware, $type . ':');
        });
    }
}