<?php
/**
 * BlackNet v2 - CSRF Middleware
 *
 * Provides CSRF protection for state-changing requests
 */

namespace BlackNet\Middleware;

use BlackNet\Security\CSRF;

class CSRFMiddleware
{
    /** @var CSRF */
    private CSRF $csrf;

    /**
     * CSRFMiddleware constructor
     */
    public function __construct()
    {
        $this->csrf = service('csrf');
    }

    /**
     * Handle middleware
     */
    public function handle(callable $next): mixed
    {
        // Only protect state-changing methods
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        if (in_array(strtoupper($method), ['POST', 'PUT', 'PATCH', 'DELETE'])) {
            if (!$this->csrf->validateToken()) {
                http_response_code(403);
                echo json_encode([
                    'error' => 'CSRF token validation failed',
                    'message' => 'Invalid or missing CSRF token'
                ]);
                exit;
            }
        }

        return $next();
    }
}