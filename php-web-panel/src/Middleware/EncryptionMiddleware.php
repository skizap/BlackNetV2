<?php
/**
 * BlackNet v2 - Encryption Middleware
 *
 * Middleware for handling encryption/decryption of request/response data
 */

namespace BlackNet\Middleware;

use BlackNet\Security\KeyManager;
use BlackNet\Security\DatabaseEncryption;
use Exception;

class EncryptionMiddleware
{
    /** @var KeyManager */
    private KeyManager $keyManager;

    /** @var DatabaseEncryption */
    private DatabaseEncryption $dbEncryption;

    /** @var array */
    private array $encryptedRoutes = [
        '/api/clients/register',
        '/api/clients/heartbeat',
        '/api/commands',
        '/api/malware'
    ];

    /** @var array */
    private array $encryptedFields = [
        'request' => ['password', 'api_key', 'secret', 'token', 'data'],
        'response' => ['data', 'result', 'payload', 'sensitive_info']
    ];

    /**
     * EncryptionMiddleware constructor
     */
    public function __construct(KeyManager $keyManager, DatabaseEncryption $dbEncryption)
    {
        $this->keyManager = $keyManager;
        $this->dbEncryption = $dbEncryption;
    }

    /**
     * Handle incoming request
     */
    public function handleRequest(): bool
    {
        try {
            $requestUri = $_SERVER['REQUEST_URI'] ?? '';
            $requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';

            // Check if route requires encryption
            if ($this->requiresEncryption($requestUri)) {
                $this->decryptRequestData();
            }

            // Encrypt sensitive fields in request
            $this->encryptSensitiveRequestFields();

            return true;

        } catch (Exception $e) {
            $this->sendErrorResponse('Request encryption failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Handle outgoing response
     */
    public function handleResponse(array $response): array
    {
        try {
            $requestUri = $_SERVER['REQUEST_URI'] ?? '';

            // Encrypt sensitive fields in response
            $response = $this->encryptSensitiveResponseFields($response);

            // Check if route requires full response encryption
            if ($this->requiresEncryption($requestUri)) {
                $response = $this->encryptResponseData($response);
            }

            return $response;

        } catch (Exception $e) {
            error_log("Response encryption failed: " . $e->getMessage());
            return [
                'error' => 'Response encryption failed',
                'message' => 'Internal server error'
            ];
        }
    }

    /**
     * Check if route requires encryption
     */
    private function requiresEncryption(string $uri): bool
    {
        foreach ($this->encryptedRoutes as $route) {
            if (strpos($uri, $route) === 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * Decrypt request data
     */
    private function decryptRequestData(): void
    {
        // Handle encrypted request body
        if ($this->isEncryptedRequest()) {
            $encryptedData = $this->getRequestBody();

            if (isset($encryptedData['encrypted']) && $encryptedData['encrypted']) {
                $decryptedData = $this->keyManager->decrypt(
                    $encryptedData['data'],
                    $encryptedData['purpose'] ?? 'encryption'
                );

                $requestData = json_decode($decryptedData, true);
                if ($requestData) {
                    $_POST = array_merge($_POST, $requestData);
                    $_REQUEST = array_merge($_REQUEST, $requestData);
                }
            }
        }
    }

    /**
     * Encrypt sensitive request fields
     */
    private function encryptSensitiveRequestFields(): void
    {
        $sensitiveFields = $this->encryptedFields['request'];

        foreach ($sensitiveFields as $field) {
            if (isset($_POST[$field])) {
                $_POST[$field] = $this->keyManager->encrypt($_POST[$field], 'encryption');
            }

            if (isset($_GET[$field])) {
                $_GET[$field] = $this->keyManager->encrypt($_GET[$field], 'encryption');
            }
        }
    }

    /**
     * Encrypt sensitive response fields
     */
    private function encryptSensitiveResponseFields(array $response): array
    {
        $sensitiveFields = $this->encryptedFields['response'];

        foreach ($sensitiveFields as $field) {
            if (isset($response[$field])) {
                $response[$field] = $this->keyManager->encrypt($response[$field], 'encryption');
            }
        }

        return $response;
    }

    /**
     * Encrypt entire response data
     */
    private function encryptResponseData(array $response): array
    {
        $jsonData = json_encode($response);
        $encryptedData = $this->keyManager->encrypt($jsonData, 'encryption');

        return [
            'encrypted' => true,
            'data' => $encryptedData,
            'algorithm' => 'AES-256-GCM',
            'purpose' => 'encryption',
            'timestamp' => date('c')
        ];
    }

    /**
     * Check if request is encrypted
     */
    private function isEncryptedRequest(): bool
    {
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';

        if (strpos($contentType, 'application/json') !== false) {
            $data = $this->getRequestBody();
            return isset($data['encrypted']) && $data['encrypted'];
        }

        return false;
    }

    /**
     * Get request body
     */
    private function getRequestBody(): array
    {
        $input = file_get_contents('php://input');
        if (!$input) {
            return [];
        }

        $data = json_decode($input, true);
        return $data ?: [];
    }

    /**
     * Send error response
     */
    private function sendErrorResponse(string $message): void
    {
        http_response_code(400);
        header('Content-Type: application/json');
        echo json_encode([
            'error' => 'Encryption Error',
            'message' => $message,
            'timestamp' => date('c')
        ]);
    }

    /**
     * Encrypt data before database storage
     */
    public function encryptForDatabase(string $table, string $field, string $data): string
    {
        return $this->dbEncryption->encryptForStorage($table, $field, $data);
    }

    /**
     * Decrypt data after database retrieval
     */
    public function decryptFromDatabase(string $table, string $field, string $encryptedData): string
    {
        return $this->dbEncryption->decryptFromStorage($table, $field, $encryptedData);
    }

    /**
     * Encrypt file content
     */
    public function encryptFile(string $filePath, string $encryptedPath): bool
    {
        try {
            if (!file_exists($filePath)) {
                throw new Exception("File not found: {$filePath}");
            }

            $content = file_get_contents($filePath);
            $encryptedContent = $this->keyManager->encrypt($content, 'file');

            return file_put_contents($encryptedPath, $encryptedContent) !== false;

        } catch (Exception $e) {
            error_log("File encryption failed: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Decrypt file content
     */
    public function decryptFile(string $encryptedPath, string $decryptedPath): bool
    {
        try {
            if (!file_exists($encryptedPath)) {
                throw new Exception("Encrypted file not found: {$encryptedPath}");
            }

            $encryptedContent = file_get_contents($encryptedPath);
            $decryptedContent = $this->keyManager->decrypt($encryptedContent, 'file');

            return file_put_contents($decryptedPath, $decryptedContent) !== false;

        } catch (Exception $e) {
            error_log("File decryption failed: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Encrypt configuration data
     */
    public function encryptConfig(array $config): array
    {
        $encryptedConfig = $config;

        $sensitiveKeys = ['password', 'secret', 'key', 'token', 'api_key', 'database'];

        foreach ($config as $key => $value) {
            if (in_array(strtolower($key), $sensitiveKeys)) {
                if (is_string($value)) {
                    $encryptedConfig[$key] = $this->keyManager->encrypt($value, 'config');
                } elseif (is_array($value)) {
                    $encryptedConfig[$key] = $this->encryptConfig($value);
                }
            }
        }

        return $encryptedConfig;
    }

    /**
     * Decrypt configuration data
     */
    public function decryptConfig(array $encryptedConfig): array
    {
        $config = $encryptedConfig;

        $sensitiveKeys = ['password', 'secret', 'key', 'token', 'api_key', 'database'];

        foreach ($encryptedConfig as $key => $value) {
            if (in_array(strtolower($key), $sensitiveKeys)) {
                if (is_string($value) && $this->isEncrypted($value)) {
                    $config[$key] = $this->keyManager->decrypt($value, 'config');
                } elseif (is_array($value)) {
                    $config[$key] = $this->decryptConfig($value);
                }
            }
        }

        return $config;
    }

    /**
     * Check if data is encrypted
     */
    private function isEncrypted(string $data): bool
    {
        // Simple heuristic: encrypted data starts with base64 pattern
        return preg_match('/^[A-Za-z0-9+\/]+=*$/', $data) && strlen($data) > 32;
    }

    /**
     * Add encrypted route
     */
    public function addEncryptedRoute(string $route): void
    {
        if (!in_array($route, $this->encryptedRoutes)) {
            $this->encryptedRoutes[] = $route;
        }
    }

    /**
     * Add encrypted field
     */
    public function addEncryptedField(string $type, string $field): void
    {
        if (isset($this->encryptedFields[$type])) {
            if (!in_array($field, $this->encryptedFields[$type])) {
                $this->encryptedFields[$type][] = $field;
            }
        }
    }

    /**
     * Get encryption statistics
     */
    public function getEncryptionStats(): array
    {
        return [
            'encrypted_routes_count' => count($this->encryptedRoutes),
            'encrypted_request_fields' => $this->encryptedFields['request'],
            'encrypted_response_fields' => $this->encryptedFields['response'],
            'key_rotation_due' => $this->keyManager->getRotationSchedule(),
            'database_encryption_stats' => $this->dbEncryption->getEncryptionStats()
        ];
    }

    /**
     * Validate encryption integrity
     */
    public function validateEncryptionIntegrity(): array
    {
        $results = [];

        // Test key manager
        try {
            $testData = 'encryption_test_' . time();
            $encrypted = $this->keyManager->encrypt($testData, 'encryption');
            $decrypted = $this->keyManager->decrypt($encrypted, 'encryption');

            $results['key_manager'] = [
                'valid' => $decrypted === $testData,
                'test_data' => $testData
            ];
        } catch (Exception $e) {
            $results['key_manager'] = [
                'valid' => false,
                'error' => $e->getMessage()
            ];
        }

        // Test database encryption
        try {
            $testTable = 'users';
            $testField = 'email';
            $testValue = 'test_' . time() . '@example.com';

            $encrypted = $this->dbEncryption->encryptForStorage($testTable, $testField, $testValue);
            $decrypted = $this->dbEncryption->decryptFromStorage($testTable, $testField, $encrypted);

            $results['database_encryption'] = [
                'valid' => $decrypted === $testValue,
                'test_value' => $testValue
            ];
        } catch (Exception $e) {
            $results['database_encryption'] = [
                'valid' => false,
                'error' => $e->getMessage()
            ];
        }

        return $results;
    }

    /**
     * Clean up expired keys
     */
    public function cleanupExpiredKeys(): int
    {
        // This would be called by a scheduled task
        // For now, just return 0
        return 0;
    }
}