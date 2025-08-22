<?php
/**
 * BlackNet v2 - Authentication Middleware
 *
 * Ensures user is authenticated before accessing protected routes
 */

namespace BlackNet\Middleware;

use BlackNet\Auth\AuthManager;
use BlackNet\Session\SessionManager;

class AuthMiddleware
{
    /** @var AuthManager */
    private AuthManager $auth;

    /** @var SessionManager */
    private SessionManager $session;

    /**
     * AuthMiddleware constructor
     */
    public function __construct()
    {
        $this->auth = service('auth');
        $this->session = service('session');
    }

    /**
     * Handle middleware
     */
    public function handle(callable $next, string $role = null): mixed
    {
        // Check if user is authenticated
        if (!$this->auth->check()) {
            // Store intended URL for redirect after login
            $currentUrl = $_SERVER['REQUEST_URI'] ?? '/';
            $this->session->set('intended', $currentUrl);

            // Redirect to login
            header('Location: /login');
            exit;
        }

        // Check role if specified
        if ($role && !$this->checkRole($role)) {
            http_response_code(403);
            echo 'Access denied. Insufficient permissions.';
            exit;
        }

        return $next();
    }

    /**
     * Check if user has required role
     */
    private function checkRole(string $role): bool
    {
        $user = $this->auth->user();

        switch ($role) {
            case 'admin':
                return $user->isAdmin();
            case 'analyst':
                return $user->isAnalyst();
            case 'user':
                return true; // All authenticated users
            default:
                return false;
        }
    }
}