<?php
/**
 * BlackNet v2 - Session Manager
 *
 * Secure session management with encryption and validation
 */

namespace BlackNet\Session;

use BlackNet\Logging\Logger;
use BlackNet\Security\Encryption;
use BlackNet\Security\KeyManager;
use BlackNet\Security\DatabaseEncryption;
use Exception;
use DateTime;
use DateTimeZone;

class SessionManager
{
    /** @var Logger */
    private Logger $logger;

    /** @var Encryption */
    private Encryption $encryption;

    /** @var KeyManager */
    private ?KeyManager $keyManager;

    /** @var DatabaseEncryption */
    private ?DatabaseEncryption $dbEncryption;

    /** @var array */
    private array $config;

    /** @var bool */
    private bool $started = false;

    /** @var string */
    private string $sessionId;

    /**
     * SessionManager constructor
     */
    public function __construct(
        array $config,
        Logger $logger,
        KeyManager $keyManager = null,
        DatabaseEncryption $dbEncryption = null
    ) {
        $this->config = array_merge([
            'lifetime' => 60, // minutes
            'secure' => true,
            'http_only' => true,
            'same_site' => 'Strict',
            'enable_encryption' => true,
            'enable_database_storage' => false,
            'ip_check' => true,
            'user_agent_check' => true,
            'regenerate_probability' => 10,
            'max_sessions_per_user' => 5
        ], $config);

        $this->logger = $logger;
        $this->encryption = new Encryption();
        $this->keyManager = $keyManager;
        $this->dbEncryption = $dbEncryption;

        $this->startSession();
    }

    /**
     * Start secure session
     */
    private function startSession(): void
    {
        if ($this->started || session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        // Configure session settings
        $this->configureSession();

        // Start session
        if (!session_start()) {
            throw new Exception('Failed to start session');
        }

        $this->started = true;
        $this->sessionId = session_id();

        // Perform security checks
        $this->performSecurityChecks();

        // Validate session integrity
        $this->validateSession();

        // Regenerate session ID periodically for security
        $this->regenerateIfNeeded();

        // Clean up expired sessions
        $this->cleanupExpiredSessions();

        $this->logger->debug('Session started successfully');
    }

    /**
     * Configure session security settings
     */
    private function configureSession(): void
    {
        // Set session configuration
        ini_set('session.name', 'BLACKNET_SESSION');
        ini_set('session.cookie_lifetime', $this->config['lifetime'] * 60);
        ini_set('session.cookie_secure', $this->config['secure'] ? '1' : '0');
        ini_set('session.cookie_httponly', $this->config['http_only'] ? '1' : '0');
        ini_set('session.cookie_samesite', $this->config['same_site']);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_cookies', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_path', '/');
        ini_set('session.cookie_domain', '');
        ini_set('session.save_handler', 'files');
        ini_set('session.save_path', sys_get_temp_dir());
        ini_set('session.gc_maxlifetime', $this->config['lifetime'] * 60);
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '100');

        // Set custom session handler for encryption
        session_set_save_handler(
            [$this, 'open'],
            [$this, 'close'],
            [$this, 'read'],
            [$this, 'write'],
            [$this, 'destroy'],
            [$this, 'gc']
        );
    }

    /**
     * Validate session integrity
     */
    private function validateSession(): void
    {
        if (!isset($_SESSION['__session_data'])) {
            $_SESSION['__session_data'] = [];
        }

        // Check session fingerprint
        $currentFingerprint = $this->generateFingerprint();
        $storedFingerprint = $_SESSION['__fingerprint'] ?? null;

        if ($storedFingerprint && $storedFingerprint !== $currentFingerprint) {
            $this->logger->warning('Session fingerprint mismatch, destroying session');
            $this->destroy(session_id());
            session_regenerate_id(true);
            $_SESSION = [];
        }

        $_SESSION['__fingerprint'] = $currentFingerprint;
    }

    /**
     * Generate session fingerprint
     */
    private function generateFingerprint(): string
    {
        $components = [
            $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
            $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? 'unknown',
            $_SERVER['HTTP_ACCEPT_ENCODING'] ?? 'unknown',
            $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            $_SERVER['HTTP_DNT'] ?? 'unknown'
        ];

        return hash('sha256', implode('|', $components));
    }

    /**
     * Regenerate session ID if needed
     */
    private function regenerateIfNeeded(): void
    {
        $regenerateAfter = 300; // 5 minutes
        $lastRegeneration = $_SESSION['__last_regeneration'] ?? 0;

        if (time() - $lastRegeneration > $regenerateAfter) {
            session_regenerate_id(true);
            $_SESSION['__last_regeneration'] = time();
            $this->logger->debug('Session ID regenerated');
        }
    }

    /**
     * Get session value
     */
    public function get(string $key, $default = null)
    {
        $this->ensureStarted();
        $data = $_SESSION['__session_data'] ?? [];

        return $data[$key] ?? $default;
    }

    /**
     * Set session value
     */
    public function set(string $key, $value): void
    {
        $this->ensureStarted();
        if (!isset($_SESSION['__session_data'])) {
            $_SESSION['__session_data'] = [];
        }

        $_SESSION['__session_data'][$key] = $value;
    }

    /**
     * Check if session key exists
     */
    public function has(string $key): bool
    {
        $this->ensureStarted();
        $data = $_SESSION['__session_data'] ?? [];

        return isset($data[$key]);
    }

    /**
     * Delete session value
     */
    public function delete(string $key): void
    {
        $this->ensureStarted();
        if (isset($_SESSION['__session_data'])) {
            unset($_SESSION['__session_data'][$key]);
        }
    }

    /**
     * Get all session data
     */
    public function all(): array
    {
        $this->ensureStarted();
        return $_SESSION['__session_data'] ?? [];
    }

    /**
     * Clear all session data
     */
    public function flush(): void
    {
        $this->ensureStarted();
        $_SESSION = [];
        session_regenerate_id(true);
    }

    /**
     * Get session ID
     */
    public function getId(): string
    {
        return session_id();
    }

    /**
     * Regenerate session ID
     */
    public function regenerate(): void
    {
        session_regenerate_id(true);
        $_SESSION['__last_regeneration'] = time();
    }

    /**
     * Set flash message
     */
    public function flash(string $key, string $message): void
    {
        $this->set("__flash_{$key}", $message);
    }

    /**
     * Get flash message
     */
    public function getFlash(string $key): ?string
    {
        $flashKey = "__flash_{$key}";
        $message = $this->get($flashKey);

        if ($message) {
            $this->delete($flashKey);
            return $message;
        }

        return null;
    }

    /**
     * Set CSRF token
     */
    public function setCsrfToken(string $token): void
    {
        $this->set('__csrf_token', $token);
    }

    /**
     * Get CSRF token
     */
    public function getCsrfToken(): ?string
    {
        return $this->get('__csrf_token');
    }

    /**
     * Ensure session is started
     */
    private function ensureStarted(): void
    {
        if (!$this->started) {
            $this->startSession();
        }
    }

    // Session handler methods for encryption

    /**
     * Open session
     */
    public function open(string $path, string $name): bool
    {
        return true;
    }

    /**
     * Close session
     */
    public function close(): bool
    {
        return true;
    }

    /**
     * Read session data
     */
    public function read(string $id): string
    {
        $file = $this->getSessionFile($id);

        if (!file_exists($file)) {
            return '';
        }

        $data = file_get_contents($file);
        if ($data === false) {
            return '';
        }

        // Decrypt data if encryption is enabled
        try {
            return $this->encryption->decrypt($data);
        } catch (Exception $e) {
            $this->logger->error('Failed to decrypt session data', [
                'session_id' => $id,
                'error' => $e->getMessage()
            ]);
            return '';
        }
    }

    /**
     * Write session data
     */
    public function write(string $id, string $data): bool
    {
        $file = $this->getSessionFile($id);

        // Encrypt data if encryption is enabled
        try {
            $encryptedData = $this->encryption->encrypt($data);
            return file_put_contents($file, $encryptedData, LOCK_EX) !== false;
        } catch (Exception $e) {
            $this->logger->error('Failed to encrypt session data', [
                'session_id' => $id,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Destroy session
     */
    public function destroy(string $id): bool
    {
        $file = $this->getSessionFile($id);

        if (file_exists($file)) {
            return unlink($file);
        }

        return true;
    }

    /**
     * Garbage collection
     */
    public function gc(int $maxLifetime): int
    {
        $sessionPath = ini_get('session.save_path');
        if (!$sessionPath) {
            return 0;
        }

        $files = glob($sessionPath . '/sess_*');
        $count = 0;

        foreach ($files as $file) {
            if (filemtime($file) + $maxLifetime < time()) {
                if (unlink($file)) {
                    $count++;
                }
            }
        }

        return $count;
    }

    /**
     * Get session file path
     */
    private function getSessionFile(string $id): string
    {
        $sessionPath = ini_get('session.save_path');
        return $sessionPath . '/sess_' . $id;
    }

    /**
     * Get session statistics
     */
    public function getStats(): array
    {
        return [
            'id' => $this->getId(),
            'name' => session_name(),
            'status' => session_status(),
            'started' => $this->started,
            'data_count' => count($this->all()),
            'last_regeneration' => $_SESSION['__last_regeneration'] ?? null,
            'encryption_enabled' => $this->config['enable_encryption'],
            'database_storage' => $this->config['enable_database_storage']
        ];
    }

    /**
     * Perform security checks
     */
    private function performSecurityChecks(): void
    {
        // Check IP address
        if ($this->config['ip_check']) {
            $this->validateIpAddress();
        }

        // Check user agent
        if ($this->config['user_agent_check']) {
            $this->validateUserAgent();
        }

        // Check session expiry
        $this->validateSessionExpiry();
    }

    /**
     * Validate IP address
     */
    private function validateIpAddress(): void
    {
        $storedIp = $this->get('client_ip');
        $currentIp = $this->getClientIp();

        if ($storedIp && $storedIp !== $currentIp) {
            $this->logSecurityEvent('ip_mismatch', [
                'stored_ip' => $storedIp,
                'current_ip' => $currentIp
            ]);
            $this->destroy(session_id());
            throw new Exception('Session IP address mismatch');
        }

        if (!$storedIp) {
            $this->set('client_ip', $currentIp);
        }
    }

    /**
     * Validate user agent
     */
    private function validateUserAgent(): void
    {
        $storedUa = $this->get('user_agent');
        $currentUa = $this->getUserAgent();

        if ($storedUa && $storedUa !== $currentUa) {
            $this->logSecurityEvent('user_agent_mismatch', [
                'stored_ua' => $storedUa,
                'current_ua' => $currentUa
            ]);
            $this->destroy(session_id());
            throw new Exception('Session user agent mismatch');
        }

        if (!$storedUa) {
            $this->set('user_agent', $currentUa);
        }
    }

    /**
     * Validate session expiry
     */
    private function validateSessionExpiry(): void
    {
        $createdAt = $this->get('created_at');
        if ($createdAt) {
            $createdTime = strtotime($createdAt);
            $currentTime = time();

            if ($currentTime - $createdTime > ($this->config['lifetime'] * 60)) {
                $this->logSecurityEvent('session_expired', [
                    'created_at' => $createdAt,
                    'lifetime' => $this->config['lifetime']
                ]);
                $this->destroy(session_id());
                throw new Exception('Session expired');
            }
        } else {
            $this->set('created_at', date('c'));
        }
    }

    /**
     * Get client IP address
     */
    private function getClientIp(): string
    {
        $headers = [
            'HTTP_CF_CONNECTING_IP',
            'HTTP_CLIENT_IP',
            'HTTP_X_FORWARDED_FOR',
            'HTTP_X_FORWARDED',
            'HTTP_X_CLUSTER_CLIENT_IP',
            'HTTP_FORWARDED_FOR',
            'HTTP_FORWARDED',
            'REMOTE_ADDR'
        ];

        foreach ($headers as $header) {
            if (!empty($_SERVER[$header])) {
                $ip = $_SERVER[$header];

                // Handle comma-separated IPs (e.g., X-Forwarded-For)
                if (strpos($ip, ',') !== false) {
                    $ip = trim(explode(',', $ip)[0]);
                }

                // Validate IP
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    return $ip;
                }
            }
        }

        return $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    }

    /**
     * Get user agent string
     */
    private function getUserAgent(): string
    {
        return $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
    }

    /**
     * Log security event
     */
    private function logSecurityEvent(string $event, array $data = []): void
    {
        $logData = array_merge($data, [
            'event' => $event,
            'session_id' => $this->sessionId,
            'timestamp' => date('c'),
            'ip' => $this->getClientIp(),
            'user_agent' => $this->getUserAgent()
        ]);

        $this->logger->warning("Security Event: {$event}", $logData);
    }

    /**
     * Clean up expired sessions
     */
    private function cleanupExpiredSessions(): void
    {
        // This would clean up expired sessions from database
        // For now, just log the cleanup
        if (mt_rand(1, 100) <= 5) { // 5% chance
            $this->logSecurityEvent('session_cleanup');
        }
    }

    /**
     * Set user session data
     */
    public function setUserSession(array $userData): void
    {
        $this->set('user_id', $userData['id']);
        $this->set('username', $userData['username']);
        $this->set('role', $userData['role'] ?? 'user');
        $this->set('permissions', $userData['permissions'] ?? []);
        $this->set('login_time', date('c'));
        $this->set('client_ip', $this->getClientIp());
        $this->set('user_agent', $this->getUserAgent());
        $this->set('created_at', date('c'));

        $this->logSecurityEvent('user_session_created', [
            'user_id' => $userData['id'],
            'username' => $userData['username']
        ]);
    }

    /**
     * Check if user is logged in
     */
    public function isLoggedIn(): bool
    {
        return $this->has('user_id') && $this->get('user_id') !== null;
    }

    /**
     * Get current user ID
     */
    public function getCurrentUserId(): ?string
    {
        return $this->get('user_id');
    }

    /**
     * Get current user data
     */
    public function getCurrentUser(): array
    {
        return [
            'id' => $this->get('user_id'),
            'username' => $this->get('username'),
            'role' => $this->get('role'),
            'permissions' => $this->get('permissions', []),
            'login_time' => $this->get('login_time')
        ];
    }

    /**
     * Check if user has permission
     */
    public function hasPermission(string $permission): bool
    {
        $permissions = $this->get('permissions', []);
        return in_array($permission, $permissions);
    }

    /**
     * Check if user has role
     */
    public function hasRole(string $role): bool
    {
        return $this->get('role') === $role;
    }

    /**
     * Validate session integrity
     */
    public function validateIntegrity(): bool
    {
        try {
            $this->performSecurityChecks();
            return true;
        } catch (Exception $e) {
            $this->logSecurityEvent('session_integrity_check_failed', [
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }
}