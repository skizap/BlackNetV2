<?php
/**
 * BlackNet v2 - JWT Authentication Middleware
 *
 * Middleware for handling JWT authentication in API requests
 */

namespace BlackNet\Middleware;

use BlackNet\Security\JWTManager;
use BlackNet\Security\KeyManager;
use Exception;

class JWTMiddleware
{
    /** @var JWTManager */
    private JWTManager $jwtManager;

    /** @var array */
    private array $publicRoutes = [
        '/api/auth/login',
        '/api/auth/register',
        '/api/auth/refresh',
        '/api/auth/forgot-password',
        '/api/health',
        '/api/version'
    ];

    /** @var array */
    private array $botRoutes = [
        '/api/clients/register',
        '/api/clients/heartbeat',
        '/api/key-exchange'
    ];

    /**
     * JWTMiddleware constructor
     */
    public function __construct(JWTManager $jwtManager)
    {
        $this->jwtManager = $jwtManager;
    }

    /**
     * Handle incoming request
     */
    public function handle(): bool
    {
        try {
            $requestUri = $_SERVER['REQUEST_URI'] ?? '';
            $requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';

            // Check if route is public
            if ($this->isPublicRoute($requestUri)) {
                return true;
            }

            // Check for Authorization header
            $authHeader = $this->getAuthorizationHeader();

            if (!$authHeader) {
                $this->sendUnauthorizedResponse('Missing Authorization header');
                return false;
            }

            // Extract token from header
            $token = $this->extractToken($authHeader);

            if (!$token) {
                $this->sendUnauthorizedResponse('Invalid Authorization header format');
                return false;
            }

            // Validate token
            $payload = $this->validateToken($token, $requestUri);

            if (!$payload) {
                return false;
            }

            // Set user context
            $this->setUserContext($payload);

            // Log successful authentication
            $this->logAuthentication($payload, $requestUri);

            return true;

        } catch (Exception $e) {
            $this->sendUnauthorizedResponse('Authentication failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Check if route is public
     */
    private function isPublicRoute(string $uri): bool
    {
        foreach ($this->publicRoutes as $route) {
            if (strpos($uri, $route) === 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * Get Authorization header
     */
    private function getAuthorizationHeader(): ?string
    {
        $headers = getallheaders();

        foreach ($headers as $name => $value) {
            if (strtolower($name) === 'authorization') {
                return $value;
            }
        }

        return null;
    }

    /**
     * Extract token from Authorization header
     */
    private function extractToken(string $authHeader): ?string
    {
        try {
            return $this->jwtManager->extractTokenFromHeader($authHeader);
        } catch (Exception $e) {
            return null;
        }
    }

    /**
     * Validate JWT token
     */
    private function validateToken(string $token, string $uri): ?array
    {
        try {
            // Determine expected token type based on route
            $expectedType = $this->getExpectedTokenType($uri);

            // Validate token
            $payload = $this->jwtManager->validateToken($token, $expectedType);

            // Additional validation for bot routes
            if ($this->isBotRoute($uri)) {
                if (!$this->validateBotToken($payload)) {
                    $this->sendUnauthorizedResponse('Invalid bot token');
                    return null;
                }
            }

            return $payload;

        } catch (Exception $e) {
            $this->sendUnauthorizedResponse($e->getMessage());
            return null;
        }
    }

    /**
     * Get expected token type for route
     */
    private function getExpectedTokenType(string $uri): ?string
    {
        if ($this->isBotRoute($uri)) {
            return 'api_key';
        }

        return 'access';
    }

    /**
     * Check if route is bot-specific
     */
    private function isBotRoute(string $uri): bool
    {
        foreach ($this->botRoutes as $route) {
            if (strpos($uri, $route) === 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * Validate bot token
     */
    private function validateBotToken(array $payload): bool
    {
        // Check if token has bot permissions
        $permissions = $payload['permissions'] ?? [];

        return in_array('bot:read', $permissions) ||
               in_array('bot:execute', $permissions) ||
               in_array('bot:admin', $permissions);
    }

    /**
     * Set user context for request
     */
    private function setUserContext(array $payload): void
    {
        // Set user ID
        $_SERVER['USER_ID'] = $payload['sub'];

        // Set client ID if present
        if (isset($payload['client_id'])) {
            $_SERVER['CLIENT_ID'] = $payload['client_id'];
        }

        // Set permissions
        $_SERVER['USER_PERMISSIONS'] = $payload['permissions'] ?? [];

        // Set roles
        $_SERVER['USER_ROLES'] = $payload['roles'] ?? [];

        // Set token type
        $_SERVER['TOKEN_TYPE'] = $payload['type'];

        // Set token ID for potential revocation
        $_SERVER['TOKEN_JTI'] = $payload['jti'];
    }

    /**
     * Send unauthorized response
     */
    private function sendUnauthorizedResponse(string $message): void
    {
        http_response_code(401);
        header('Content-Type: application/json');
        header('WWW-Authenticate: Bearer realm="BlackNET v2 API"');

        echo json_encode([
            'error' => 'Unauthorized',
            'message' => $message,
            'timestamp' => date('c')
        ]);

        // Log authentication failure
        error_log("Authentication failed: {$message} - IP: {$_SERVER['REMOTE_ADDR']} - URI: {$_SERVER['REQUEST_URI']}");
    }

    /**
     * Log successful authentication
     */
    private function logAuthentication(array $payload, string $uri): void
    {
        $userId = $payload['sub'];
        $tokenType = $payload['type'];
        $clientId = $payload['client_id'] ?? 'web';

        error_log("Authentication successful: User {$userId} ({$tokenType}) - Client: {$clientId} - URI: {$uri} - IP: {$_SERVER['REMOTE_ADDR']}");
    }

    /**
     * Check if user has permission
     */
    public static function hasPermission(string $permission): bool
    {
        $userPermissions = $_SERVER['USER_PERMISSIONS'] ?? [];
        return in_array($permission, $userPermissions);
    }

    /**
     * Check if user has role
     */
    public static function hasRole(string $role): bool
    {
        $userRoles = $_SERVER['USER_ROLES'] ?? [];
        return in_array($role, $userRoles);
    }

    /**
     * Get current user ID
     */
    public static function getCurrentUserId(): ?string
    {
        return $_SERVER['USER_ID'] ?? null;
    }

    /**
     * Get current client ID
     */
    public static function getCurrentClientId(): ?string
    {
        return $_SERVER['CLIENT_ID'] ?? null;
    }

    /**
     * Get current token type
     */
    public static function getCurrentTokenType(): ?string
    {
        return $_SERVER['TOKEN_TYPE'] ?? null;
    }

    /**
     * Validate API key for bot authentication
     */
    public function validateApiKey(string $apiKey): ?array
    {
        try {
            $payload = $this->jwtManager->validateToken($apiKey, 'api_key');

            if (!$this->validateBotToken($payload)) {
                return null;
            }

            return $payload;

        } catch (Exception $e) {
            return null;
        }
    }

    /**
     * Create API key for bot
     */
    public function createApiKey(array $clientData): string
    {
        return $this->jwtManager->generateApiKey($clientData);
    }

    /**
     * Refresh access token
     */
    public function refreshToken(string $refreshToken): array
    {
        return $this->jwtManager->refreshAccessToken($refreshToken);
    }

    /**
     * Revoke token
     */
    public function revokeToken(string $jti): bool
    {
        return $this->jwtManager->revokeToken($jti);
    }

    /**
     * Get token information
     */
    public function getTokenInfo(string $token): array
    {
        return $this->jwtManager->getTokenInfo($token);
    }

    /**
     * Add public route
     */
    public function addPublicRoute(string $route): void
    {
        if (!in_array($route, $this->publicRoutes)) {
            $this->publicRoutes[] = $route;
        }
    }

    /**
     * Add bot route
     */
    public function addBotRoute(string $route): void
    {
        if (!in_array($route, $this->botRoutes)) {
            $this->botRoutes[] = $route;
        }
    }

    /**
     * Get authentication statistics
     */
    public function getAuthStats(): array
    {
        return [
            'public_routes_count' => count($this->publicRoutes),
            'bot_routes_count' => count($this->botRoutes),
            'current_user_id' => self::getCurrentUserId(),
            'current_client_id' => self::getCurrentClientId(),
            'current_token_type' => self::getCurrentTokenType(),
            'user_permissions' => $_SERVER['USER_PERMISSIONS'] ?? [],
            'user_roles' => $_SERVER['USER_ROLES'] ?? []
        ];
    }
}