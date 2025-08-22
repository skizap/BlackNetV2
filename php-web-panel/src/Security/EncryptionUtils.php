<?php
/**
 * BlackNet v2 - Encryption Utilities
 *
 * Helper functions and utilities for encryption operations
 */

namespace BlackNet\Security;

use Exception;

class EncryptionUtils
{
    /**
     * Generate a cryptographically secure random string
     */
    public static function generateRandomString(int $length = 32): string
    {
        return bin2hex(random_bytes($length));
    }

    /**
     * Generate a secure random integer
     */
    public static function generateRandomInt(int $min = 0, int $max = PHP_INT_MAX): int
    {
        return random_int($min, $max);
    }

    /**
     * Generate a secure random float between 0 and 1
     */
    public static function generateRandomFloat(): float
    {
        return random_int(0, PHP_INT_MAX) / PHP_INT_MAX;
    }

    /**
     * Generate a secure password
     */
    public static function generatePassword(
        int $length = 16,
        bool $includeUppercase = true,
        bool $includeLowercase = true,
        bool $includeNumbers = true,
        bool $includeSymbols = true
    ): string {
        $chars = '';

        if ($includeLowercase) {
            $chars .= 'abcdefghijklmnopqrstuvwxyz';
        }
        if ($includeUppercase) {
            $chars .= 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        }
        if ($includeNumbers) {
            $chars .= '0123456789';
        }
        if ($includeSymbols) {
            $chars .= '!@#$%^&*()_+-=[]{}|;:,.<>?';
        }

        if (empty($chars)) {
            throw new Exception('At least one character type must be included');
        }

        $password = '';
        $charsLength = strlen($chars);

        for ($i = 0; $i < $length; $i++) {
            $password .= $chars[random_int(0, $charsLength - 1)];
        }

        return $password;
    }

    /**
     * Hash data using multiple algorithms
     */
    public static function hashData(string $data, string $algorithm = 'sha256'): string
    {
        return hash($algorithm, $data);
    }

    /**
     * Hash data with key (HMAC)
     */
    public static function hashDataWithKey(string $data, string $key, string $algorithm = 'sha256'): string
    {
        return hash_hmac($algorithm, $data, $key);
    }

    /**
     * Verify HMAC
     */
    public static function verifyHmac(string $data, string $hmac, string $key, string $algorithm = 'sha256'): bool
    {
        return hash_equals(self::hashDataWithKey($data, $key, $algorithm), $hmac);
    }

    /**
     * Generate a secure token
     */
    public static function generateToken(int $length = 32): string
    {
        return self::generateRandomString($length);
    }

    /**
     * Generate a secure API key
     */
    public static function generateApiKey(string $prefix = 'ak', int $length = 32): string
    {
        return $prefix . '_' . self::generateRandomString($length);
    }

    /**
     * Generate a secure JWT secret
     */
    public static function generateJwtSecret(int $length = 64): string
    {
        return self::generateRandomString($length);
    }

    /**
     * Generate encryption keys
     */
    public static function generateEncryptionKey(int $length = 32): string
    {
        return bin2hex(random_bytes($length));
    }

    /**
     * Generate RSA key pair
     */
    public static function generateRsaKeyPair(int $keySize = 2048): array
    {
        $privateKey = openssl_pkey_new([
            'private_key_bits' => $keySize,
            'private_key_type' => OPENSSL_KEYTYPE_RSA
        ]);

        openssl_pkey_export($privateKey, $privateKeyPem);

        $publicKey = openssl_pkey_get_details($privateKey);
        $publicKeyPem = $publicKey['key'];

        return [
            'private_key' => $privateKeyPem,
            'public_key' => $publicKeyPem
        ];
    }

    /**
     * Encrypt data with RSA public key
     */
    public static function encryptWithRsaPublicKey(string $data, string $publicKey): string
    {
        openssl_public_encrypt($data, $encrypted, $publicKey);
        return base64_encode($encrypted);
    }

    /**
     * Decrypt data with RSA private key
     */
    public static function decryptWithRsaPrivateKey(string $encryptedData, string $privateKey): string
    {
        $data = base64_decode($encryptedData);
        openssl_private_decrypt($data, $decrypted, $privateKey);
        return $decrypted;
    }

    /**
     * Sign data with RSA private key
     */
    public static function signData(string $data, string $privateKey): string
    {
        openssl_sign($data, $signature, $privateKey, OPENSSL_ALGO_SHA256);
        return base64_encode($signature);
    }

    /**
     * Verify signature with RSA public key
     */
    public static function verifySignature(string $data, string $signature, string $publicKey): bool
    {
        $signatureBytes = base64_decode($signature);
        return openssl_verify($data, $signatureBytes, $publicKey, OPENSSL_ALGO_SHA256) === 1;
    }

    /**
     * Generate a secure salt
     */
    public static function generateSalt(int $length = 32): string
    {
        return self::generateRandomString($length);
    }

    /**
     * Hash password with salt
     */
    public static function hashPassword(string $password, string $salt = null): string
    {
        if ($salt === null) {
            $salt = self::generateSalt();
        }

        $hashedPassword = password_hash($password, PASSWORD_ARGON2ID, [
            'memory_cost' => 65536,
            'time_cost' => 4,
            'threads' => 3
        ]);

        return $salt . ':' . $hashedPassword;
    }

    /**
     * Verify password against hash
     */
    public static function verifyPassword(string $password, string $hashedPassword): bool
    {
        $parts = explode(':', $hashedPassword, 2);

        if (count($parts) !== 2) {
            return false;
        }

        $salt = $parts[0];
        $hash = $parts[1];

        return password_verify($password, $hash);
    }

    /**
     * Check if password needs rehash
     */
    public static function passwordNeedsRehash(string $hashedPassword): bool
    {
        $parts = explode(':', $hashedPassword, 2);

        if (count($parts) !== 2) {
            return true;
        }

        $hash = $parts[1];

        return password_needs_rehash($hash, PASSWORD_ARGON2ID, [
            'memory_cost' => 65536,
            'time_cost' => 4,
            'threads' => 3
        ]);
    }

    /**
     * Generate a secure nonce
     */
    public static function generateNonce(int $length = 16): string
    {
        return bin2hex(random_bytes($length));
    }

    /**
     * Generate initialization vector
     */
    public static function generateIv(string $cipher = 'aes-256-gcm'): string
    {
        $ivLength = openssl_cipher_iv_length($cipher);
        return random_bytes($ivLength);
    }

    /**
     * Base64 encode with URL safety
     */
    public static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * Base64 decode with URL safety
     */
    public static function base64UrlDecode(string $data): string
    {
        return base64_decode(strtr($data, '-_', '+/'));
    }

    /**
     * Encrypt data with multiple layers
     */
    public static function encryptMultiLayer(string $data, array $keys): string
    {
        $encrypted = $data;

        foreach ($keys as $key) {
            $iv = self::generateIv();
            $encrypted = openssl_encrypt(
                $encrypted,
                'aes-256-gcm',
                $key,
                OPENSSL_RAW_DATA,
                $iv,
                $tag
            );
            $encrypted = $iv . $tag . $encrypted;
        }

        return base64_encode($encrypted);
    }

    /**
     * Decrypt data with multiple layers
     */
    public static function decryptMultiLayer(string $encryptedData, array $keys): string
    {
        $data = base64_decode($encryptedData);
        $decrypted = $data;

        foreach (array_reverse($keys) as $key) {
            $ivLength = openssl_cipher_iv_length('aes-256-gcm');
            $tagLength = 16;

            $iv = substr($decrypted, 0, $ivLength);
            $tag = substr($decrypted, $ivLength, $tagLength);
            $ciphertext = substr($decrypted, $ivLength + $tagLength);

            $decrypted = openssl_decrypt(
                $ciphertext,
                'aes-256-gcm',
                $key,
                OPENSSL_RAW_DATA,
                $iv,
                $tag
            );
        }

        return $decrypted;
    }

    /**
     * Generate a secure backup code
     */
    public static function generateBackupCode(int $length = 10): string
    {
        $code = '';
        for ($i = 0; $i < $length; $i++) {
            $code .= random_int(0, 9);
        }
        return $code;
    }

    /**
     * Generate multiple backup codes
     */
    public static function generateBackupCodes(int $count = 10, int $length = 10): array
    {
        $codes = [];
        for ($i = 0; $i < $count; $i++) {
            $codes[] = self::generateBackupCode($length);
        }
        return $codes;
    }

    /**
     * Hash backup code for storage
     */
    public static function hashBackupCode(string $code): string
    {
        return password_hash($code, PASSWORD_ARGON2ID);
    }

    /**
     * Verify backup code
     */
    public static function verifyBackupCode(string $code, string $hash): bool
    {
        return password_verify($code, $hash);
    }

    /**
     * Generate a secure recovery token
     */
    public static function generateRecoveryToken(): string
    {
        return self::generateRandomString(64);
    }

    /**
     * Generate a secure invitation code
     */
    public static function generateInvitationCode(int $length = 8): string
    {
        $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        $code = '';

        for ($i = 0; $i < $length; $i++) {
            $code .= $chars[random_int(0, strlen($chars) - 1)];
        }

        return $code;
    }

    /**
     * Generate a secure PIN
     */
    public static function generatePin(int $length = 6): string
    {
        $pin = '';
        for ($i = 0; $i < $length; $i++) {
            $pin .= random_int(0, 9);
        }
        return $pin;
    }

    /**
     * Calculate password strength
     */
    public static function calculatePasswordStrength(string $password): array
    {
        $score = 0;
        $feedback = [];

        // Length check
        if (strlen($password) >= 8) {
            $score += 10;
        } else {
            $feedback[] = 'Password should be at least 8 characters long';
        }

        if (strlen($password) >= 12) {
            $score += 10;
        }

        // Character variety checks
        if (preg_match('/[a-z]/', $password)) {
            $score += 15;
        } else {
            $feedback[] = 'Add lowercase letters';
        }

        if (preg_match('/[A-Z]/', $password)) {
            $score += 15;
        } else {
            $feedback[] = 'Add uppercase letters';
        }

        if (preg_match('/[0-9]/', $password)) {
            $score += 15;
        } else {
            $feedback[] = 'Add numbers';
        }

        if (preg_match('/[^a-zA-Z0-9]/', $password)) {
            $score += 15;
        } else {
            $feedback[] = 'Add special characters';
        }

        // Common patterns check
        if (preg_match('/(.)\1{2,}/', $password)) {
            $score -= 10;
            $feedback[] = 'Avoid repeating characters';
        }

        if (preg_match('/123|234|345|456|567|678|789|890|abc|bcd|cde|def|efg|fgh|ghi|hij|ijk|jkl|klm|lmn|mno|nop|opq|pqr|qrs|rst|stu|tuv|uvw|vwx|wxy|xyz/i', $password)) {
            $score -= 10;
            $feedback[] = 'Avoid common sequences';
        }

        // Determine strength level
        if ($score >= 70) {
            $strength = 'strong';
        } elseif ($score >= 50) {
            $strength = 'medium';
        } else {
            $strength = 'weak';
        }

        return [
            'score' => max(0, min(100, $score)),
            'strength' => $strength,
            'feedback' => $feedback
        ];
    }

    /**
     * Sanitize encryption output
     */
    public static function sanitizeEncryptionOutput(string $data): string
    {
        return preg_replace('/[^A-Za-z0-9+\/=]/', '', $data);
    }

    /**
     * Validate encryption key format
     */
    public static function validateEncryptionKey(string $key, int $expectedLength = 64): bool
    {
        return strlen($key) === $expectedLength && ctype_xdigit($key);
    }

    /**
     * Validate base64 format
     */
    public static function validateBase64(string $data): bool
    {
        return preg_match('/^[A-Za-z0-9+\/=]+$/', $data) === 1;
    }

    /**
     * Get supported encryption algorithms
     */
    public static function getSupportedAlgorithms(): array
    {
        return [
            'symmetric' => [
                'aes-128-gcm',
                'aes-192-gcm',
                'aes-256-gcm',
                'aes-128-cbc',
                'aes-192-cbc',
                'aes-256-cbc',
                'chacha20-poly1305'
            ],
            'asymmetric' => [
                'rsa-2048',
                'rsa-3072',
                'rsa-4096',
                'ecdsa-p256',
                'ecdsa-p384',
                'ecdsa-p521'
            ],
            'hash' => [
                'sha256',
                'sha384',
                'sha512',
                'blake2b',
                'blake2s'
            ]
        ];
    }

    /**
     * Get encryption security levels
     */
    public static function getSecurityLevels(): array
    {
        return [
            'low' => [
                'algorithms' => ['aes-128-gcm'],
                'key_sizes' => [16],
                'description' => 'Basic security for non-sensitive data'
            ],
            'medium' => [
                'algorithms' => ['aes-192-gcm', 'chacha20-poly1305'],
                'key_sizes' => [24, 32],
                'description' => 'Standard security for most applications'
            ],
            'high' => [
                'algorithms' => ['aes-256-gcm'],
                'key_sizes' => [32],
                'description' => 'High security for sensitive data'
            ],
            'maximum' => [
                'algorithms' => ['aes-256-gcm', 'rsa-4096'],
                'key_sizes' => [32, 512],
                'description' => 'Maximum security with asymmetric encryption'
            ]
        ];
    }
}