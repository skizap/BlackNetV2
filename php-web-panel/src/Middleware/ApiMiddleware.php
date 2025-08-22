<?php
/**
 * BlackNet v2 - API Middleware
 *
 * Handles API-specific functionality like JSON responses and API keys
 */

namespace BlackNet\Middleware;

use BlackNet\Auth\AuthManager;

class ApiMiddleware
{
    /** @var AuthManager */
    private AuthManager $auth;

    /**
     * ApiMiddleware constructor
     */
    public function __construct()
    {
        $this->auth = service('auth');
    }

    /**
     * Handle middleware
     */
    public function handle(callable $next): mixed
    {
        // Set JSON content type for API responses
        header('Content-Type: application/json');

        // Add CORS headers if enabled
        if (config('api.enable_cors', false)) {
            $allowedOrigins = config('api.cors_origins', ['*']);
            $origin = $_SERVER['HTTP_ORIGIN'] ?? '';

            if (in_array('*', $allowedOrigins) || in_array($origin, $allowedOrigins)) {
                header('Access-Control-Allow-Origin: ' . $origin);
                header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
                header('Access-Control-Allow-Headers: Content-Type, Authorization, X-CSRF-Token');
                header('Access-Control-Allow-Credentials: true');
            }
        }

        // Handle preflight OPTIONS requests
        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            http_response_code(200);
            exit;
        }

        // Check API rate limit
        $this->checkApiRateLimit();

        // For API routes, we might want to check for API keys instead of session
        $this->checkApiAuthentication();

        return $next();
    }

    /**
     * Check API rate limit
     */
    private function checkApiRateLimit(): void
    {
        $rateLimiter = service('rateLimiter');
        $apiLimit = config('api.rate_limit', 1000);
        $apiWindow = config('api.cache_ttl', 300);

        // Use a different key for API rate limiting
        $key = 'api_' . md5($_SERVER['REMOTE_ADDR'] ?? 'unknown');

        if (!$rateLimiter->checkLimit($key)) {
            http_response_code(429);
            echo json_encode([
                'error' => 'Too Many Requests',
                'message' => 'API rate limit exceeded. Please try again later.'
            ]);
            exit;
        }
    }

    /**
     * Check API authentication
     */
    private function checkApiAuthentication(): void
    {
        // Check for Authorization header (Bearer token)
        $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';

        if (strpos($authHeader, 'Bearer ') === 0) {
            $token = substr($authHeader, 7);

            // Verify API token
            if (!$this->verifyApiToken($token)) {
                http_response_code(401);
                echo json_encode([
                    'error' => 'Unauthorized',
                    'message' => 'Invalid API token'
                ]);
                exit;
            }
        } else {
            // Fall back to session authentication
            if (!$this->auth->check()) {
                http_response_code(401);
                echo json_encode([
                    'error' => 'Unauthorized',
                    'message' => 'Authentication required'
                ]);
                exit;
            }
        }
    }

    /**
     * Verify API token
     */
    private function verifyApiToken(string $token): bool
    {
        // In a real application, you would verify against a database of API tokens
        // For now, we'll just check if it's a valid format
        return strlen($token) >= 32 && ctype_alnum($token);
    }
}