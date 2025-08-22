<?php
/**
 * BlackNet v2 - Encryption Manager
 *
 * Secure encryption and decryption with multiple algorithms
 */

namespace BlackNet\Security;

use Exception;

class Encryption
{
    /** @var string */
    private string $key;

    /** @var string */
    private string $cipher;

    /** @var int */
    private int $keyLength;

    /**
     * Encryption constructor
     */
    public function __construct(string $key = null, string $cipher = 'aes-256-gcm')
    {
        $this->cipher = $cipher;
        $this->keyLength = $this->getKeyLength($cipher);

        // Use provided key or generate from APP_KEY
        $this->key = $key ?? $this->deriveKey(getenv('APP_KEY') ?: 'default-key-change-in-production');

        if (strlen($this->key) !== $this->keyLength) {
            throw new Exception("Invalid key length for cipher {$cipher}");
        }
    }

    /**
     * Encrypt data
     */
    public function encrypt(string $data): string
    {
        try {
            $iv = random_bytes(openssl_cipher_iv_length($this->cipher));
            $tag = '';

            $encrypted = openssl_encrypt(
                $data,
                $this->cipher,
                $this->key,
                OPENSSL_RAW_DATA,
                $iv,
                $tag,
                '',
                16 // 16 bytes for GCM tag
            );

            if ($encrypted === false) {
                throw new Exception('Encryption failed');
            }

            // Combine iv, tag, and encrypted data
            $result = $iv . $tag . $encrypted;

            // Encode as base64 for safe storage
            return base64_encode($result);

        } catch (Exception $e) {
            throw new Exception('Encryption error: ' . $e->getMessage());
        }
    }

    /**
     * Decrypt data
     */
    public function decrypt(string $encryptedData): string
    {
        try {
            // Decode from base64
            $data = base64_decode($encryptedData);
            if ($data === false) {
                throw new Exception('Invalid base64 encoding');
            }

            $ivLength = openssl_cipher_iv_length($this->cipher);
            $tagLength = 16; // GCM tag length

            if (strlen($data) < $ivLength + $tagLength) {
                throw new Exception('Invalid encrypted data length');
            }

            // Extract iv, tag, and encrypted data
            $iv = substr($data, 0, $ivLength);
            $tag = substr($data, $ivLength, $tagLength);
            $encrypted = substr($data, $ivLength + $tagLength);

            $decrypted = openssl_decrypt(
                $encrypted,
                $this->cipher,
                $this->key,
                OPENSSL_RAW_DATA,
                $iv,
                $tag
            );

            if ($decrypted === false) {
                throw new Exception('Decryption failed');
            }

            return $decrypted;

        } catch (Exception $e) {
            throw new Exception('Decryption error: ' . $e->getMessage());
        }
    }

    /**
     * Encrypt data with password
     */
    public function encryptWithPassword(string $data, string $password): string
    {
        try {
            // Derive key from password
            $key = $this->deriveKeyFromPassword($password);

            // Generate salt
            $salt = random_bytes(16);

            // Create cipher instance with derived key
            $tempEncryption = new self($key, $this->cipher);

            // Encrypt data
            $encrypted = $tempEncryption->encrypt($data);

            // Combine salt and encrypted data
            $result = $salt . $encrypted;

            return base64_encode($result);

        } catch (Exception $e) {
            throw new Exception('Password encryption error: ' . $e->getMessage());
        }
    }

    /**
     * Decrypt data with password
     */
    public function decryptWithPassword(string $encryptedData, string $password): string
    {
        try {
            // Decode from base64
            $data = base64_decode($encryptedData);
            if ($data === false) {
                throw new Exception('Invalid base64 encoding');
            }

            // Extract salt and encrypted data
            $salt = substr($data, 0, 16);
            $encrypted = substr($data, 16);

            // Derive key from password and salt
            $key = $this->deriveKeyFromPassword($password, $salt);

            // Create cipher instance with derived key
            $tempEncryption = new self($key, $this->cipher);

            // Decrypt data
            return $tempEncryption->decrypt($encrypted);

        } catch (Exception $e) {
            throw new Exception('Password decryption error: ' . $e->getMessage());
        }
    }

    /**
     * Hash data with key
     */
    public function hash(string $data, string $key = null): string
    {
        $key = $key ?? $this->key;
        return hash_hmac('sha256', $data, $key);
    }

    /**
     * Verify hash
     */
    public function verifyHash(string $data, string $hash, string $key = null): bool
    {
        return hash_equals($this->hash($data, $key), $hash);
    }

    /**
     * Generate random key
     */
    public function generateKey(): string
    {
        return random_bytes($this->keyLength);
    }

    /**
     * Generate random string
     */
    public function generateRandomString(int $length = 32): string
    {
        $bytes = random_bytes($length);
        return bin2hex($bytes);
    }

    /**
     * Derive key from input
     */
    private function deriveKey(string $input): string
    {
        return hash_hkdf('sha256', $input, $this->keyLength, 'blacknet-encryption-key');
    }

    /**
     * Derive key from password
     */
    private function deriveKeyFromPassword(string $password, string $salt = ''): string
    {
        return hash_pbkdf2('sha256', $password, $salt, 10000, $this->keyLength, true);
    }

    /**
     * Get key length for cipher
     */
    private function getKeyLength(string $cipher): int
    {
        return match ($cipher) {
            'aes-128-gcm', 'aes-128-cbc' => 16,
            'aes-192-gcm', 'aes-192-cbc' => 24,
            'aes-256-gcm', 'aes-256-cbc' => 32,
            'chacha20-poly1305' => 32,
            default => 32
        };
    }

    /**
     * Check if cipher is supported
     */
    public function isCipherSupported(string $cipher): bool
    {
        return in_array($cipher, openssl_get_cipher_methods());
    }

    /**
     * Get supported ciphers
     */
    public function getSupportedCiphers(): array
    {
        return openssl_get_cipher_methods();
    }

    /**
     * Encrypt file
     */
    public function encryptFile(string $inputPath, string $outputPath): bool
    {
        try {
            if (!file_exists($inputPath)) {
                throw new Exception('Input file does not exist');
            }

            $data = file_get_contents($inputPath);
            $encrypted = $this->encrypt($data);

            return file_put_contents($outputPath, $encrypted) !== false;

        } catch (Exception $e) {
            throw new Exception('File encryption error: ' . $e->getMessage());
        }
    }

    /**
     * Decrypt file
     */
    public function decryptFile(string $inputPath, string $outputPath): bool
    {
        try {
            if (!file_exists($inputPath)) {
                throw new Exception('Input file does not exist');
            }

            $encrypted = file_get_contents($inputPath);
            $decrypted = $this->decrypt($encrypted);

            return file_put_contents($outputPath, $decrypted) !== false;

        } catch (Exception $e) {
            throw new Exception('File decryption error: ' . $e->getMessage());
        }
    }

    /**
     * Get encryption info
     */
    public function getInfo(): array
    {
        return [
            'cipher' => $this->cipher,
            'key_length' => $this->keyLength,
            'supported_ciphers' => $this->getSupportedCiphers(),
            'openssl_version' => OPENSSL_VERSION_TEXT
        ];
    }
}