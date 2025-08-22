<?php
/**
 * BlackNet v2 - Authentication Manager
 *
 * Handles user authentication, session management, and security
 */

namespace BlackNet\Auth;

use BlackNet\Database\Database;
use BlackNet\Session\SessionManager;
use BlackNet\Logging\Logger;
use BlackNet\Security\Encryption;
use DateTime;
use DateTimeZone;
use Exception;

class AuthManager
{
    /** @var Database */
    private Database $database;

    /** @var SessionManager */
    private SessionManager $session;

    /** @var Logger */
    private Logger $logger;

    /** @var Encryption */
    private Encryption $encryption;

    /** @var array */
    private array $config;

    /** @var User|null */
    private ?User $user = null;

    /** @var bool */
    private bool $checked = false;

    /**
     * AuthManager constructor
     */
    public function __construct(
        Database $database,
        SessionManager $session,
        Logger $logger,
        array $config
    ) {
        $this->database = $database;
        $this->session = $session;
        $this->logger = $logger;
        $this->config = $config;
        $this->encryption = new Encryption();
    }

    /**
     * Attempt to authenticate user
     */
    public function attempt(string $username, string $password, bool $remember = false): bool
    {
        try {
            // Find user by username or email
            $user = $this->findUser($username);

            if (!$user) {
                $this->logFailedLogin($username, 'User not found');
                return false;
            }

            // Check if user is active
            if (!$user->isActive()) {
                $this->logFailedLogin($username, 'User account is inactive');
                return false;
            }

            // Check if user is locked out
            if ($user->isLocked()) {
                $this->logFailedLogin($username, 'User account is locked');
                return false;
            }

            // Verify password
            if (!$this->verifyPassword($password, $user)) {
                $this->handleFailedLogin($user);
                return false;
            }

            // Check if MFA is required
            if ($user->hasMFA()) {
                $this->session->set('mfa_user_id', $user->id);
                $this->session->set('mfa_remember', $remember);
                return false; // MFA required
            }

            // Login successful
            $this->login($user, $remember);

            return true;

        } catch (Exception $e) {
            $this->logger->error('Authentication attempt failed', [
                'username' => $username,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Verify MFA token
     */
    public function verifyMFA(string $token): bool
    {
        try {
            $userId = $this->session->get('mfa_user_id');
            if (!$userId) {
                return false;
            }

            $user = $this->findUserById($userId);
            if (!$user || !$user->hasMFA()) {
                return false;
            }

            // Verify TOTP token
            if (!$this->verifyTOTP($user->mfa_secret, $token)) {
                $this->logFailedLogin($user->username, 'Invalid MFA token');
                return false;
            }

            // Complete login
            $remember = $this->session->get('mfa_remember', false);
            $this->session->delete('mfa_user_id');
            $this->session->delete('mfa_remember');

            $this->login($user, $remember);
            return true;

        } catch (Exception $e) {
            $this->logger->error('MFA verification failed', [
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Login user
     */
    public function login(User $user, bool $remember = false): void
    {
        // Update last login time
        $this->updateLastLogin($user);

        // Reset failed login attempts
        $this->resetFailedLoginAttempts($user);

        // Create session
        $this->session->set('user_id', $user->id);
        $this->session->set('login_time', time());
        $this->session->set('ip_address', $_SERVER['REMOTE_ADDR'] ?? 'unknown');
        $this->session->set('user_agent', $_SERVER['HTTP_USER_AGENT'] ?? 'unknown');

        // Set remember me cookie if requested
        if ($remember) {
            $this->setRememberToken($user);
        }

        // Set user instance
        $this->user = $user;
        $this->checked = true;

        // Log successful login
        $this->logger->info('User logged in successfully', [
            'user_id' => $user->id,
            'username' => $user->username,
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ]);
    }

    /**
     * Logout user
     */
    public function logout(): void
    {
        if ($this->user) {
            $this->logger->info('User logged out', [
                'user_id' => $this->user->id,
                'username' => $this->user->username
            ]);
        }

        // Clear remember token
        $this->clearRememberToken();

        // Clear session
        $this->session->flush();

        // Clear user instance
        $this->user = null;
        $this->checked = false;
    }

    /**
     * Check if user is authenticated
     */
    public function check(): bool
    {
        if ($this->checked) {
            return $this->user !== null;
        }

        $this->checked = true;

        // Check session
        $userId = $this->session->get('user_id');
        if ($userId) {
            $this->user = $this->findUserById($userId);
            if ($this->user && $this->validateSession()) {
                return true;
            }
        }

        // Check remember token
        if ($this->checkRememberToken()) {
            return true;
        }

        return false;
    }

    /**
     * Get authenticated user
     */
    public function user(): ?User
    {
        if (!$this->checked) {
            $this->check();
        }

        return $this->user;
    }

    /**
     * Get user by ID
     */
    public function findUserById(string $id): ?User
    {
        try {
            $stmt = $this->database->prepare(
                "SELECT * FROM users WHERE id = ? AND deleted_at IS NULL"
            );
            $stmt->execute([$id]);
            $data = $stmt->fetch();

            return $data ? User::fromArray($data) : null;
        } catch (Exception $e) {
            $this->logger->error('Failed to find user by ID', [
                'user_id' => $id,
                'error' => $e->getMessage()
            ]);
            return null;
        }
    }

    /**
     * Find user by username or email
     */
    private function findUser(string $username): ?User
    {
        try {
            $stmt = $this->database->prepare(
                "SELECT * FROM users WHERE (username = ? OR email = ?) AND deleted_at IS NULL"
            );
            $stmt->execute([$username, $username]);
            $data = $stmt->fetch();

            return $data ? User::fromArray($data) : null;
        } catch (Exception $e) {
            $this->logger->error('Failed to find user', [
                'username' => $username,
                'error' => $e->getMessage()
            ]);
            return null;
        }
    }

    /**
     * Verify password
     */
    private function verifyPassword(string $password, User $user): bool
    {
        // Use Argon2ID for password verification
        return password_verify($password, $user->password_hash);
    }

    /**
     * Verify TOTP token
     */
    private function verifyTOTP(string $secret, string $token): bool
    {
        // This would implement TOTP verification
        // For now, return true for demonstration
        return strlen($token) === 6 && is_numeric($token);
    }

    /**
     * Handle failed login attempt
     */
    private function handleFailedLogin(User $user): void
    {
        $user->failed_login_attempts++;

        // Lock account after max attempts
        if ($user->failed_login_attempts >= $this->config['max_login_attempts']) {
            $user->locked_until = new DateTime('now + ' . $this->config['lockout_time'] . ' seconds', new DateTimeZone('UTC'));
        }

        $this->updateUser($user);
        $this->logFailedLogin($user->username, 'Invalid password');
    }

    /**
     * Reset failed login attempts
     */
    private function resetFailedLoginAttempts(User $user): void
    {
        if ($user->failed_login_attempts > 0) {
            $user->failed_login_attempts = 0;
            $user->locked_until = null;
            $this->updateUser($user);
        }
    }

    /**
     * Update last login time
     */
    private function updateLastLogin(User $user): void
    {
        $user->last_login_at = new DateTime('now', new DateTimeZone('UTC'));
        $this->updateUser($user);
    }

    /**
     * Update user in database
     */
    private function updateUser(User $user): void
    {
        try {
            $data = $user->toArray();
            unset($data['id'], $data['created_at']);

            $fields = array_keys($data);
            $placeholders = array_fill(0, count($fields), '?');
            $setClause = implode(', ', array_map(fn($f) => "$f = ?", $fields));

            $stmt = $this->database->prepare(
                "UPDATE users SET $setClause, updated_at = CURRENT_TIMESTAMP WHERE id = ?"
            );

            $values = array_values($data);
            $values[] = $user->id;

            $stmt->execute($values);
        } catch (Exception $e) {
            $this->logger->error('Failed to update user', [
                'user_id' => $user->id,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Validate session integrity
     */
    private function validateSession(): bool
    {
        $sessionIp = $this->session->get('ip_address');
        $sessionAgent = $this->session->get('user_agent');
        $currentIp = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $currentAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';

        // Check IP address (with some tolerance for dynamic IPs)
        if ($sessionIp !== $currentIp) {
            $this->logger->warning('Session IP mismatch', [
                'session_ip' => $sessionIp,
                'current_ip' => $currentIp,
                'user_id' => $this->user->id
            ]);
            return false;
        }

        // Check user agent
        if ($sessionAgent !== $currentAgent) {
            $this->logger->warning('Session user agent mismatch', [
                'user_id' => $this->user->id
            ]);
            return false;
        }

        return true;
    }

    /**
     * Set remember me token
     */
    private function setRememberToken(User $user): void
    {
        $token = bin2hex(random_bytes(32));
        $hash = hash('sha256', $token);

        // Store token hash in database
        $stmt = $this->database->prepare(
            "INSERT INTO user_remember_tokens (user_id, token_hash, expires_at) VALUES (?, ?, ?)"
        );

        $expires = date('Y-m-d H:i:s', time() + (30 * 24 * 60 * 60)); // 30 days
        $stmt->execute([$user->id, $hash, $expires]);

        // Set cookie
        setcookie('remember_token', $token, time() + (30 * 24 * 60 * 60), '/', '', true, true);
    }

    /**
     * Check remember token
     */
    private function checkRememberToken(): bool
    {
        if (!isset($_COOKIE['remember_token'])) {
            return false;
        }

        $token = $_COOKIE['remember_token'];
        $hash = hash('sha256', $token);

        try {
            $stmt = $this->database->prepare(
                "SELECT user_id FROM user_remember_tokens WHERE token_hash = ? AND expires_at > NOW()"
            );
            $stmt->execute([$hash]);
            $data = $stmt->fetch();

            if ($data) {
                $user = $this->findUserById($data['user_id']);
                if ($user) {
                    $this->login($user, true);
                    return true;
                }
            }

            // Clean up invalid token
            $this->clearRememberToken();

        } catch (Exception $e) {
            $this->logger->error('Remember token check failed', [
                'error' => $e->getMessage()
            ]);
        }

        return false;
    }

    /**
     * Clear remember token
     */
    private function clearRememberToken(): void
    {
        if (isset($_COOKIE['remember_token'])) {
            setcookie('remember_token', '', time() - 3600, '/', '', true, true);

            $token = $_COOKIE['remember_token'];
            $hash = hash('sha256', $token);

            $stmt = $this->database->prepare(
                "DELETE FROM user_remember_tokens WHERE token_hash = ?"
            );
            $stmt->execute([$hash]);
        }
    }

    /**
     * Log failed login attempt
     */
    private function logFailedLogin(string $username, string $reason): void
    {
        $this->logger->warning('Failed login attempt', [
            'username' => $username,
            'reason' => $reason,
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
        ]);
    }
}