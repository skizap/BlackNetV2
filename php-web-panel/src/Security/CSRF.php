<?php
/**
 * BlackNet v2 - CSRF Protection
 *
 * Cross-Site Request Forgery protection with secure token generation
 */

namespace BlackNet\Security;

use BlackNet\Session\SessionManager;
use BlackNet\Logging\Logger;
use Exception;

class CSRF
{
    /** @var SessionManager */
    private SessionManager $session;

    /** @var Logger */
    private Logger $logger;

    /** @var array */
    private array $config;

    /** @var string */
    private const TOKEN_KEY = '__csrf_token';

    /** @var string */
    private const TOKENS_KEY = '__csrf_tokens';

    /**
     * CSRF constructor
     */
    public function __construct(SessionManager $session, array $config)
    {
        $this->session = $session;
        $this->config = $config;
        $this->logger = new Logger(['log_path' => __DIR__ . '/../../logs/csrf.log']);
    }

    /**
     * Generate CSRF token
     */
    public function generateToken(): string
    {
        try {
            $token = bin2hex(random_bytes($this->config['csrf_token_length'] / 2));

            // Store token in session
            $tokens = $this->getStoredTokens();
            $tokens[] = $token;

            // Keep only last 10 tokens to prevent session bloat
            if (count($tokens) > 10) {
                $tokens = array_slice($tokens, -10);
            }

            $this->session->set(self::TOKENS_KEY, $tokens);
            $this->session->setCsrfToken($token);

            $this->logger->debug('CSRF token generated', [
                'token_length' => strlen($token)
            ]);

            return $token;

        } catch (Exception $e) {
            $this->logger->error('CSRF token generation failed', [
                'error' => $e->getMessage()
            ]);
            throw new Exception('Failed to generate CSRF token');
        }
    }

    /**
     * Validate CSRF token
     */
    public function validateToken(string $token = null): bool
    {
        try {
            // Get token from request if not provided
            if ($token === null) {
                $token = $this->getTokenFromRequest();
            }

            if (empty($token)) {
                $this->logger->warning('CSRF token missing');
                return false;
            }

            // Check token length
            if (strlen($token) !== $this->config['csrf_token_length']) {
                $this->logger->warning('CSRF token invalid length', [
                    'expected' => $this->config['csrf_token_length'],
                    'actual' => strlen($token)
                ]);
                return false;
            }

            // Check if token is in stored tokens
            $tokens = $this->getStoredTokens();
            if (!in_array($token, $tokens)) {
                $this->logger->warning('CSRF token not found in stored tokens');
                return false;
            }

            // Remove used token (one-time use)
            $this->removeToken($token);

            $this->logger->debug('CSRF token validated successfully');
            return true;

        } catch (Exception $e) {
            $this->logger->error('CSRF token validation failed', [
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Get current CSRF token
     */
    public function getToken(): string
    {
        $token = $this->session->getCsrfToken();

        if (!$token) {
            $token = $this->generateToken();
        }

        return $token;
    }

    /**
     * Get token from request
     */
    private function getTokenFromRequest(): ?string
    {
        // Check POST data
        if (isset($_POST['_token'])) {
            return $_POST['_token'];
        }

        // Check headers (for AJAX requests)
        $headers = getallheaders();
        if (isset($headers['X-CSRF-Token'])) {
            return $headers['X-CSRF-Token'];
        }

        // Check custom header
        if (isset($headers['X-XSRF-TOKEN'])) {
            return $headers['X-XSRF-TOKEN'];
        }

        return null;
    }

    /**
     * Get stored tokens
     */
    private function getStoredTokens(): array
    {
        return $this->session->get(self::TOKENS_KEY, []);
    }

    /**
     * Remove used token
     */
    private function removeToken(string $token): void
    {
        $tokens = $this->getStoredTokens();
        $tokens = array_filter($tokens, fn($t) => $t !== $token);
        $this->session->set(self::TOKENS_KEY, array_values($tokens));

        // Clear current token if it matches
        if ($this->session->getCsrfToken() === $token) {
            $this->session->setCsrfToken('');
        }
    }

    /**
     * Clear all tokens
     */
    public function clearTokens(): void
    {
        $this->session->delete(self::TOKENS_KEY);
        $this->session->setCsrfToken('');
        $this->logger->debug('CSRF tokens cleared');
    }

    /**
     * Validate token for specific action
     */
    public function validateTokenForAction(string $action, string $token = null): bool
    {
        if (!$this->validateToken($token)) {
            return false;
        }

        // Log the action for audit
        $this->logger->info('CSRF token validated for action', [
            'action' => $action,
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ]);

        return true;
    }

    /**
     * Generate token for specific form
     */
    public function generateTokenForForm(string $formId): string
    {
        $token = $this->generateToken();

        // Store form-specific token
        $formTokens = $this->session->get('__csrf_form_tokens', []);
        $formTokens[$formId] = $token;
        $this->session->set('__csrf_form_tokens', $formTokens);

        return $token;
    }

    /**
     * Validate token for specific form
     */
    public function validateTokenForForm(string $formId, string $token = null): bool
    {
        $formTokens = $this->session->get('__csrf_form_tokens', []);

        if (!isset($formTokens[$formId])) {
            $this->logger->warning('CSRF form token not found', [
                'form_id' => $formId
            ]);
            return false;
        }

        if ($formTokens[$formId] !== $token) {
            $this->logger->warning('CSRF form token mismatch', [
                'form_id' => $formId
            ]);
            return false;
        }

        // Remove used form token
        unset($formTokens[$formId]);
        $this->session->set('__csrf_form_tokens', $formTokens);

        return $this->validateToken($token);
    }

    /**
     * Get CSRF token as meta tag
     */
    public function getMetaTag(): string
    {
        $token = $this->getToken();
        return '<meta name="csrf-token" content="' . htmlspecialchars($token) . '">';
    }

    /**
     * Get CSRF token as JavaScript variable
     */
    public function getJavaScript(): string
    {
        $token = $this->getToken();
        return 'window.csrfToken = "' . htmlspecialchars($token) . '";';
    }

    /**
     * Check if request should be protected
     */
    public function shouldProtectRequest(): bool
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        return in_array(strtoupper($method), ['POST', 'PUT', 'PATCH', 'DELETE']);
    }

    /**
     * Get protection statistics
     */
    public function getStats(): array
    {
        return [
            'current_token' => $this->session->getCsrfToken() ? 'present' : 'none',
            'stored_tokens_count' => count($this->getStoredTokens()),
            'form_tokens_count' => count($this->session->get('__csrf_form_tokens', [])),
            'token_length' => $this->config['csrf_token_length']
        ];
    }
}