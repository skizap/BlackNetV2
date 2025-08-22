<?php
/**
 * BlackNet v2 - Secure Key Management System
 *
 * Centralized key management with encryption, rotation, and secure storage
 */

namespace BlackNet\Security;

use Exception;
use DateTime;
use DateTimeZone;

class KeyManager
{
    /** @var string */
    private string $masterKey;

    /** @var string */
    private string $keyStorePath;

    /** @var array */
    private array $keyCache = [];

    /** @var int */
    private int $keyRotationDays = 90;

    /** @var string */
    private string $algorithm = 'aes-256-gcm';

    /**
     * KeyManager constructor
     */
    public function __construct(string $masterKey = null, string $keyStorePath = null)
    {
        $this->keyStorePath = $keyStorePath ?? __DIR__ . '/../../config/keys.json.enc';

        // Use provided master key or derive from environment
        $this->masterKey = $masterKey ?? $this->deriveMasterKey();

        // Ensure key store directory exists
        $this->ensureKeyStoreDirectory();

        // Initialize key store if it doesn't exist
        if (!file_exists($this->keyStorePath)) {
            $this->initializeKeyStore();
        }

        // Load keys into cache
        $this->loadKeys();
    }

    /**
     * Derive master key from environment variables
     */
    private function deriveMasterKey(): string
    {
        $envKey = getenv('BLACKNET_MASTER_KEY');
        if (!$envKey) {
            throw new Exception('BLACKNET_MASTER_KEY environment variable not set');
        }

        // Derive master key using HKDF
        return hash_hkdf('sha256', $envKey, 32, 'blacknet-master-key');
    }

    /**
     * Ensure key store directory exists
     */
    private function ensureKeyStoreDirectory(): void
    {
        $directory = dirname($this->keyStorePath);
        if (!is_dir($directory)) {
            mkdir($directory, 0700, true);
        }
    }

    /**
     * Initialize key store with default keys
     */
    private function initializeKeyStore(): void
    {
        $initialKeys = [
            'encryption' => $this->generateKey('encryption'),
            'authentication' => $this->generateKey('authentication'),
            'session' => $this->generateKey('session'),
            'api' => $this->generateKey('api'),
            'database' => $this->generateKey('database')
        ];

        $keyStore = [
            'version' => '1.0',
            'created_at' => (new DateTime('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s'),
            'keys' => $initialKeys,
            'metadata' => []
        ];

        $this->saveKeyStore($keyStore);
    }

    /**
     * Generate a new key with metadata
     */
    private function generateKey(string $purpose): array
    {
        $keyId = bin2hex(random_bytes(16));
        $keyValue = random_bytes(32); // 256-bit key
        $createdAt = new DateTime('now', new DateTimeZone('UTC'));

        return [
            'id' => $keyId,
            'value' => base64_encode($keyValue),
            'purpose' => $purpose,
            'algorithm' => $this->algorithm,
            'created_at' => $createdAt->format('Y-m-d H:i:s'),
            'expires_at' => $createdAt->modify("+{$this->keyRotationDays} days")->format('Y-m-d H:i:s'),
            'status' => 'active',
            'version' => 1
        ];
    }

    /**
     * Load keys from encrypted storage
     */
    private function loadKeys(): void
    {
        try {
            $encryptedData = file_get_contents($this->keyStorePath);
            $keyStore = $this->decryptKeyStore($encryptedData);
            $this->keyCache = $keyStore['keys'];
        } catch (Exception $e) {
            throw new Exception('Failed to load key store: ' . $e->getMessage());
        }
    }

    /**
     * Save key store to encrypted storage
     */
    private function saveKeyStore(array $keyStore): void
    {
        try {
            $jsonData = json_encode($keyStore, JSON_PRETTY_PRINT);
            $encryptedData = $this->encryptKeyStore($jsonData);
            file_put_contents($this->keyStorePath, $encryptedData, LOCK_EX);
            chmod($this->keyStorePath, 0600);
        } catch (Exception $e) {
            throw new Exception('Failed to save key store: ' . $e->getMessage());
        }
    }

    /**
     * Encrypt key store data
     */
    private function encryptKeyStore(string $data): string
    {
        $iv = random_bytes(openssl_cipher_iv_length($this->algorithm));
        $tag = '';

        $encrypted = openssl_encrypt(
            $data,
            $this->algorithm,
            $this->masterKey,
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );

        if ($encrypted === false) {
            throw new Exception('Key store encryption failed');
        }

        // Combine iv, tag, and encrypted data
        return base64_encode($iv . $tag . $encrypted);
    }

    /**
     * Decrypt key store data
     */
    private function decryptKeyStore(string $encryptedData): array
    {
        $data = base64_decode($encryptedData);
        if ($data === false) {
            throw new Exception('Invalid key store encoding');
        }

        $ivLength = openssl_cipher_iv_length($this->algorithm);
        $tagLength = 16; // GCM tag length

        if (strlen($data) < $ivLength + $tagLength) {
            throw new Exception('Invalid key store data length');
        }

        $iv = substr($data, 0, $ivLength);
        $tag = substr($data, $ivLength, $tagLength);
        $encrypted = substr($data, $ivLength + $tagLength);

        $decrypted = openssl_decrypt(
            $encrypted,
            $this->algorithm,
            $this->masterKey,
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );

        if ($decrypted === false) {
            throw new Exception('Key store decryption failed');
        }

        return json_decode($decrypted, true);
    }

    /**
     * Get active key for a specific purpose
     */
    public function getKey(string $purpose): string
    {
        if (!isset($this->keyCache[$purpose])) {
            throw new Exception("No key found for purpose: {$purpose}");
        }

        $keyData = $this->keyCache[$purpose];

        // Check if key is expired
        if ($this->isKeyExpired($keyData)) {
            $this->rotateKey($purpose);
            $keyData = $this->keyCache[$purpose];
        }

        return base64_decode($keyData['value']);
    }

    /**
     * Get key metadata
     */
    public function getKeyInfo(string $purpose): array
    {
        if (!isset($this->keyCache[$purpose])) {
            throw new Exception("No key found for purpose: {$purpose}");
        }

        return $this->keyCache[$purpose];
    }

    /**
     * Rotate key for a specific purpose
     */
    public function rotateKey(string $purpose): void
    {
        $this->keyCache[$purpose] = $this->generateKey($purpose);

        // Save updated key store
        $keyStore = [
            'version' => '1.0',
            'updated_at' => (new DateTime('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s'),
            'keys' => $this->keyCache,
            'metadata' => []
        ];

        $this->saveKeyStore($keyStore);

        // Log key rotation
        error_log("Key rotated for purpose: {$purpose}");
    }

    /**
     * Check if key is expired
     */
    private function isKeyExpired(array $keyData): bool
    {
        $expiresAt = new DateTime($keyData['expires_at'], new DateTimeZone('UTC'));
        $now = new DateTime('now', new DateTimeZone('UTC'));

        return $now > $expiresAt;
    }

    /**
     * Generate a new key for a specific purpose
     */
    public function createKey(string $purpose): string
    {
        $this->keyCache[$purpose] = $this->generateKey($purpose);

        // Save updated key store
        $keyStore = [
            'version' => '1.0',
            'updated_at' => (new DateTime('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s'),
            'keys' => $this->keyCache,
            'metadata' => []
        ];

        $this->saveKeyStore($keyStore);

        return base64_decode($this->keyCache[$purpose]['value']);
    }

    /**
     * Encrypt data with purpose-specific key
     */
    public function encrypt(string $data, string $purpose = 'encryption'): string
    {
        $key = $this->getKey($purpose);
        $iv = random_bytes(openssl_cipher_iv_length($this->algorithm));
        $tag = '';

        $encrypted = openssl_encrypt(
            $data,
            $this->algorithm,
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );

        if ($encrypted === false) {
            throw new Exception('Encryption failed');
        }

        // Return base64 encoded iv + tag + encrypted data
        return base64_encode($iv . $tag . $encrypted);
    }

    /**
     * Decrypt data with purpose-specific key
     */
    public function decrypt(string $encryptedData, string $purpose = 'encryption'): string
    {
        $key = $this->getKey($purpose);
        $data = base64_decode($encryptedData);

        if ($data === false) {
            throw new Exception('Invalid encrypted data encoding');
        }

        $ivLength = openssl_cipher_iv_length($this->algorithm);
        $tagLength = 16;

        if (strlen($data) < $ivLength + $tagLength) {
            throw new Exception('Invalid encrypted data length');
        }

        $iv = substr($data, 0, $ivLength);
        $tag = substr($data, $ivLength, $tagLength);
        $encrypted = substr($data, $ivLength + $tagLength);

        $decrypted = openssl_decrypt(
            $encrypted,
            $this->algorithm,
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );

        if ($decrypted === false) {
            throw new Exception('Decryption failed');
        }

        return $decrypted;
    }

    /**
     * Get all key information (for admin purposes)
     */
    public function getAllKeysInfo(): array
    {
        $info = [];
        foreach ($this->keyCache as $purpose => $keyData) {
            $info[$purpose] = [
                'id' => $keyData['id'],
                'purpose' => $keyData['purpose'],
                'algorithm' => $keyData['algorithm'],
                'created_at' => $keyData['created_at'],
                'expires_at' => $keyData['expires_at'],
                'status' => $keyData['status'],
                'version' => $keyData['version']
            ];
        }
        return $info;
    }

    /**
     * Check if all keys are valid and not expired
     */
    public function validateAllKeys(): array
    {
        $results = [];
        foreach ($this->keyCache as $purpose => $keyData) {
            $isExpired = $this->isKeyExpired($keyData);
            $results[$purpose] = [
                'valid' => !$isExpired,
                'expired' => $isExpired,
                'expires_at' => $keyData['expires_at']
            ];
        }
        return $results;
    }

    /**
     * Get key rotation schedule
     */
    public function getRotationSchedule(): array
    {
        $schedule = [];
        foreach ($this->keyCache as $purpose => $keyData) {
            $expiresAt = new DateTime($keyData['expires_at'], new DateTimeZone('UTC'));
            $now = new DateTime('now', new DateTimeZone('UTC'));
            $daysUntilExpiry = $now->diff($expiresAt)->days;

            $schedule[$purpose] = [
                'expires_at' => $keyData['expires_at'],
                'days_until_expiry' => $daysUntilExpiry,
                'needs_rotation' => $daysUntilExpiry <= 7 // Rotate if expires within 7 days
            ];
        }
        return $schedule;
    }
}