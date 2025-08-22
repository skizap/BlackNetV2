<?php
/**
 * BlackNet v2 - JWT Authentication Manager
 *
 * Secure JWT token management with OAuth2 support
 */

namespace BlackNet\Security;

use Exception;
use DateTime;
use DateTimeZone;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Firebase\JWT\SignatureInvalidException;
use Firebase\JWT\BeforeValidException;
use Firebase\JWT\ExpiredException;

class JWTManager
{
    /** @var KeyManager */
    private KeyManager $keyManager;

    /** @var array */
    private array $config;

    /** @var string */
    private string $algorithm = 'RS256';

    /**
     * JWTManager constructor
     */
    public function __construct(KeyManager $keyManager, array $config = [])
    {
        $this->keyManager = $keyManager;
        $this->config = array_merge([
            'issuer' => 'blacknet-v2',
            'audience' => 'blacknet-api',
            'access_token_ttl' => 3600, // 1 hour
            'refresh_token_ttl' => 604800, // 7 days
            'leeway' => 60, // 1 minute clock skew tolerance
            'require_kid' => true,
            'max_tokens_per_user' => 10
        ], $config);

        // Set JWT leeway for clock skew
        JWT::$leeway = $this->config['leeway'];
    }

    /**
     * Generate access token
     */
    public function generateAccessToken(array $userData): string
    {
        $now = new DateTime('now', new DateTimeZone('UTC'));
        $expiresAt = clone $now;
        $expiresAt->modify("+{$this->config['access_token_ttl']} seconds");

        $payload = [
            'iss' => $this->config['issuer'],
            'aud' => $this->config['audience'],
            'iat' => $now->getTimestamp(),
            'nbf' => $now->getTimestamp(),
            'exp' => $expiresAt->getTimestamp(),
            'jti' => $this->generateJTI(),
            'sub' => $userData['id'],
            'type' => 'access',
            'permissions' => $userData['permissions'] ?? [],
            'roles' => $userData['roles'] ?? [],
            'client_id' => $userData['client_id'] ?? null
        ];

        // Add key ID for key rotation support
        $keyId = $this->getCurrentKeyId();
        $payload['kid'] = $keyId;

        // Get private key for signing
        $privateKey = $this->getPrivateKey();

        return JWT::encode($payload, $privateKey, $this->algorithm, $keyId);
    }

    /**
     * Generate refresh token
     */
    public function generateRefreshToken(array $userData): string
    {
        $now = new DateTime('now', new DateTimeZone('UTC'));
        $expiresAt = clone $now;
        $expiresAt->modify("+{$this->config['refresh_token_ttl']} seconds");

        $payload = [
            'iss' => $this->config['issuer'],
            'aud' => $this->config['audience'],
            'iat' => $now->getTimestamp(),
            'nbf' => $now->getTimestamp(),
            'exp' => $expiresAt->getTimestamp(),
            'jti' => $this->generateJTI(),
            'sub' => $userData['id'],
            'type' => 'refresh',
            'client_id' => $userData['client_id'] ?? null
        ];

        // Add key ID
        $keyId = $this->getCurrentKeyId();
        $payload['kid'] = $keyId;

        // Get private key for signing
        $privateKey = $this->getPrivateKey();

        return JWT::encode($payload, $privateKey, $this->algorithm, $keyId);
    }

    /**
     * Generate API key for bot authentication
     */
    public function generateApiKey(array $clientData): string
    {
        $now = new DateTime('now', new DateTimeZone('UTC'));
        $expiresAt = clone $now;
        $expiresAt->modify('+365 days'); // API keys last 1 year

        $payload = [
            'iss' => $this->config['issuer'],
            'aud' => $this->config['audience'],
            'iat' => $now->getTimestamp(),
            'nbf' => $now->getTimestamp(),
            'exp' => $expiresAt->getTimestamp(),
            'jti' => $this->generateJTI(),
            'sub' => $clientData['client_id'],
            'type' => 'api_key',
            'permissions' => ['bot:read', 'bot:execute'],
            'client_type' => 'bot'
        ];

        // Add key ID
        $keyId = $this->getCurrentKeyId();
        $payload['kid'] = $keyId;

        // Get private key for signing
        $privateKey = $this->getPrivateKey();

        return JWT::encode($payload, $privateKey, $this->algorithm, $keyId);
    }

    /**
     * Validate JWT token
     */
    public function validateToken(string $token, string $expectedType = null): array
    {
        try {
            // Decode token header to get key ID
            $header = $this->decodeHeader($token);
            $keyId = $header['kid'] ?? null;

            if ($this->config['require_kid'] && !$keyId) {
                throw new Exception('Missing key ID in token');
            }

            // Get public key for verification
            $publicKey = $this->getPublicKey($keyId);

            // Decode and verify token
            $payload = JWT::decode($token, new Key($publicKey, $this->algorithm));

            // Convert to array
            $payloadArray = json_decode(json_encode($payload), true);

            // Validate token type
            if ($expectedType && ($payloadArray['type'] ?? null) !== $expectedType) {
                throw new Exception("Invalid token type. Expected: {$expectedType}");
            }

            // Check if token is revoked
            if ($this->isTokenRevoked($payloadArray['jti'])) {
                throw new Exception('Token has been revoked');
            }

            return $payloadArray;

        } catch (SignatureInvalidException $e) {
            throw new Exception('Invalid token signature');
        } catch (BeforeValidException $e) {
            throw new Exception('Token is not yet valid');
        } catch (ExpiredException $e) {
            throw new Exception('Token has expired');
        } catch (Exception $e) {
            throw new Exception('Token validation failed: ' . $e->getMessage());
        }
    }

    /**
     * Refresh access token using refresh token
     */
    public function refreshAccessToken(string $refreshToken): array
    {
        try {
            // Validate refresh token
            $payload = $this->validateToken($refreshToken, 'refresh');

            // Get user data for new access token
            $userData = $this->getUserData($payload['sub']);

            // Generate new access token
            $accessToken = $this->generateAccessToken($userData);

            // Optionally rotate refresh token
            $newRefreshToken = $this->generateRefreshToken($userData);

            // Revoke old refresh token
            $this->revokeToken($payload['jti']);

            return [
                'access_token' => $accessToken,
                'refresh_token' => $newRefreshToken,
                'token_type' => 'Bearer',
                'expires_in' => $this->config['access_token_ttl']
            ];

        } catch (Exception $e) {
            throw new Exception('Token refresh failed: ' . $e->getMessage());
        }
    }

    /**
     * Revoke token
     */
    public function revokeToken(string $jti): bool
    {
        try {
            // In production, store revoked tokens in database/cache
            // For now, we'll use a simple file-based approach
            $revokedTokensFile = __DIR__ . '/../../config/revoked_tokens.json';

            $revokedTokens = [];
            if (file_exists($revokedTokensFile)) {
                $revokedTokens = json_decode(file_get_contents($revokedTokensFile), true) ?? [];
            }

            $revokedTokens[$jti] = time();

            // Clean up expired revocations (older than 30 days)
            $cutoff = time() - (30 * 24 * 60 * 60);
            $revokedTokens = array_filter($revokedTokens, function($timestamp) use ($cutoff) {
                return $timestamp > $cutoff;
            });

            file_put_contents($revokedTokensFile, json_encode($revokedTokens, JSON_PRETTY_PRINT));
            chmod($revokedTokensFile, 0600);

            return true;

        } catch (Exception $e) {
            error_log("Failed to revoke token: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Check if token is revoked
     */
    public function isTokenRevoked(string $jti): bool
    {
        try {
            $revokedTokensFile = __DIR__ . '/../../config/revoked_tokens.json';

            if (!file_exists($revokedTokensFile)) {
                return false;
            }

            $revokedTokens = json_decode(file_get_contents($revokedTokensFile), true) ?? [];

            return isset($revokedTokens[$jti]);

        } catch (Exception $e) {
            error_log("Failed to check token revocation: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Generate unique token identifier
     */
    private function generateJTI(): string
    {
        return bin2hex(random_bytes(32));
    }

    /**
     * Get current key ID
     */
    private function getCurrentKeyId(): string
    {
        return 'auth-key-v1'; // In production, get from key manager
    }

    /**
     * Get private key for signing
     */
    private function getPrivateKey(): string
    {
        // In production, get from secure key store
        $keyPath = __DIR__ . '/../../config/auth_private.pem';

        if (!file_exists($keyPath)) {
            $this->generateKeyPair();
        }

        return file_get_contents($keyPath);
    }

    /**
     * Get public key for verification
     */
    private function getPublicKey(string $keyId = null): string
    {
        // In production, get from secure key store
        $keyPath = __DIR__ . '/../../config/auth_public.pem';

        if (!file_exists($keyPath)) {
            $this->generateKeyPair();
        }

        return file_get_contents($keyPath);
    }

    /**
     * Generate RSA key pair for JWT signing
     */
    private function generateKeyPair(): void
    {
        $privateKey = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA
        ]);

        // Export private key
        openssl_pkey_export($privateKey, $privateKeyPem);

        // Export public key
        $publicKey = openssl_pkey_get_details($privateKey);
        $publicKeyPem = $publicKey['key'];

        // Save keys
        $privateKeyPath = __DIR__ . '/../../config/auth_private.pem';
        $publicKeyPath = __DIR__ . '/../../config/auth_public.pem';

        file_put_contents($privateKeyPath, $privateKeyPem);
        file_put_contents($publicKeyPath, $publicKeyPem);

        chmod($privateKeyPath, 0600);
        chmod($publicKeyPath, 0644);
    }

    /**
     * Decode JWT header without verification
     */
    private function decodeHeader(string $token): array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            throw new Exception('Invalid JWT format');
        }

        $header = base64_decode(str_replace(['-', '_'], ['+', '/'], $parts[0]));
        return json_decode($header, true);
    }

    /**
     * Get user data for token generation
     */
    private function getUserData(string $userId): array
    {
        // In production, fetch from database
        // For now, return mock data
        return [
            'id' => $userId,
            'permissions' => ['read', 'write'],
            'roles' => ['user']
        ];
    }

    /**
     * Extract token from Authorization header
     */
    public function extractTokenFromHeader(string $header): string
    {
        if (preg_match('/Bearer\s+(.+)$/i', $header, $matches)) {
            return $matches[1];
        }

        throw new Exception('Invalid Authorization header format');
    }

    /**
     * Create OAuth2 authorization code
     */
    public function createAuthorizationCode(array $data): string
    {
        $now = new DateTime('now', new DateTimeZone('UTC'));
        $expiresAt = clone $now;
        $expiresAt->modify('+600 seconds'); // 10 minutes

        $payload = [
            'iss' => $this->config['issuer'],
            'aud' => $this->config['audience'],
            'iat' => $now->getTimestamp(),
            'nbf' => $now->getTimestamp(),
            'exp' => $expiresAt->getTimestamp(),
            'jti' => $this->generateJTI(),
            'type' => 'authorization_code',
            'client_id' => $data['client_id'],
            'redirect_uri' => $data['redirect_uri'],
            'scope' => $data['scope'] ?? 'openid profile',
            'user_id' => $data['user_id']
        ];

        $keyId = $this->getCurrentKeyId();
        $payload['kid'] = $keyId;

        $privateKey = $this->getPrivateKey();

        return JWT::encode($payload, $privateKey, $this->algorithm, $keyId);
    }

    /**
     * Validate OAuth2 authorization code
     */
    public function validateAuthorizationCode(string $code, string $clientId): array
    {
        $payload = $this->validateToken($code, 'authorization_code');

        if ($payload['client_id'] !== $clientId) {
            throw new Exception('Client ID mismatch');
        }

        return $payload;
    }

    /**
     * Get token information
     */
    public function getTokenInfo(string $token): array
    {
        try {
            $payload = $this->validateToken($token);

            return [
                'valid' => true,
                'user_id' => $payload['sub'],
                'type' => $payload['type'],
                'expires_at' => date('c', $payload['exp']),
                'issued_at' => date('c', $payload['iat']),
                'permissions' => $payload['permissions'] ?? [],
                'roles' => $payload['roles'] ?? []
            ];

        } catch (Exception $e) {
            return [
                'valid' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Clean up expired revoked tokens
     */
    public function cleanupRevokedTokens(): int
    {
        try {
            $revokedTokensFile = __DIR__ . '/../../config/revoked_tokens.json';

            if (!file_exists($revokedTokensFile)) {
                return 0;
            }

            $revokedTokens = json_decode(file_get_contents($revokedTokensFile), true) ?? [];

            // Remove tokens revoked more than 30 days ago
            $cutoff = time() - (30 * 24 * 60 * 60);
            $originalCount = count($revokedTokens);
            $revokedTokens = array_filter($revokedTokens, function($timestamp) use ($cutoff) {
                return $timestamp > $cutoff;
            });

            $removedCount = $originalCount - count($revokedTokens);

            if ($removedCount > 0) {
                file_put_contents($revokedTokensFile, json_encode($revokedTokens, JSON_PRETTY_PRINT));
            }

            return $removedCount;

        } catch (Exception $e) {
            error_log("Failed to cleanup revoked tokens: " . $e->getMessage());
            return 0;
        }
    }
}