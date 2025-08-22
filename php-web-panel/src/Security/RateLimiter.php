<?php
/**
 * BlackNet v2 - Rate Limiter
 *
 * Rate limiting and brute force protection
 */

namespace BlackNet\Security;

use BlackNet\Logging\Logger;
use Exception;

class RateLimiter
{
    /** @var Logger */
    private Logger $logger;

    /** @var array */
    private array $config;

    /** @var string */
    private string $storagePath;

    /**
     * RateLimiter constructor
     */
    public function __construct(array $config, Logger $logger)
    {
        $this->config = $config;
        $this->logger = $logger;
        $this->storagePath = __DIR__ . '/../../storage/ratelimit/';

        $this->initializeStorage();
    }

    /**
     * Check rate limit
     */
    public function checkLimit(string $key = null): bool
    {
        $key = $key ?? $this->getDefaultKey();

        try {
            $attempts = $this->getAttempts($key);
            $windowStart = $this->getWindowStart($key);

            // Check if we're in a new window
            if ($this->isNewWindow($windowStart)) {
                $this->resetAttempts($key);
                return true;
            }

            // Check if limit exceeded
            if ($attempts >= $this->config['rate_limit_requests']) {
                $this->logger->warning('Rate limit exceeded', [
                    'key' => $key,
                    'attempts' => $attempts,
                    'limit' => $this->config['rate_limit_requests'],
                    'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
                ]);
                return false;
            }

            // Increment attempts
            $this->incrementAttempts($key);
            return true;

        } catch (Exception $e) {
            $this->logger->error('Rate limiter error', [
                'error' => $e->getMessage(),
                'key' => $key
            ]);
            // Allow request on error to prevent blocking legitimate users
            return true;
        }
    }

    /**
     * Check brute force protection
     */
    public function checkBruteForce(string $key): bool
    {
        try {
            $failures = $this->getFailures($key);
            $lastFailure = $this->getLastFailure($key);

            // Check if account is locked
            if ($this->isLocked($key)) {
                $this->logger->warning('Brute force protection: Account locked', [
                    'key' => $key,
                    'failures' => $failures,
                    'last_failure' => $lastFailure
                ]);
                return false;
            }

            return true;

        } catch (Exception $e) {
            $this->logger->error('Brute force check error', [
                'error' => $e->getMessage(),
                'key' => $key
            ]);
            return true;
        }
    }

    /**
     * Record failed attempt
     */
    public function recordFailure(string $key): void
    {
        try {
            $failures = $this->getFailures($key) + 1;
            $this->setFailures($key, $failures);
            $this->setLastFailure($key, time());

            $this->logger->info('Failed attempt recorded', [
                'key' => $key,
                'failures' => $failures
            ]);

        } catch (Exception $e) {
            $this->logger->error('Failed to record failure', [
                'error' => $e->getMessage(),
                'key' => $key
            ]);
        }
    }

    /**
     * Record successful attempt
     */
    public function recordSuccess(string $key): void
    {
        try {
            $this->resetFailures($key);
            $this->logger->debug('Success recorded, failures reset', [
                'key' => $key
            ]);

        } catch (Exception $e) {
            $this->logger->error('Failed to record success', [
                'error' => $e->getMessage(),
                'key' => $key
            ]);
        }
    }

    /**
     * Get remaining attempts
     */
    public function getRemainingAttempts(string $key): int
    {
        $attempts = $this->getAttempts($key);
        return max(0, $this->config['rate_limit_requests'] - $attempts);
    }

    /**
     * Get time until reset
     */
    public function getTimeUntilReset(string $key): int
    {
        $windowStart = $this->getWindowStart($key);
        $windowEnd = $windowStart + $this->config['rate_limit_window'];
        return max(0, $windowEnd - time());
    }

    /**
     * Get lock time remaining
     */
    public function getLockTimeRemaining(string $key): int
    {
        $lockUntil = $this->getLockUntil($key);
        return max(0, $lockUntil - time());
    }

    /**
     * Get default key for rate limiting
     */
    private function getDefaultKey(): string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
        return 'rate_limit:' . md5($ip . $userAgent);
    }

    /**
     * Get key for brute force protection
     */
    public function getBruteForceKey(string $identifier): string
    {
        return 'bruteforce:' . md5($identifier);
    }

    /**
     * Initialize storage directory
     */
    private function initializeStorage(): void
    {
        if (!is_dir($this->storagePath)) {
            mkdir($this->storagePath, 0750, true);
        }
    }

    /**
     * Get storage file path
     */
    private function getStoragePath(string $key): string
    {
        return $this->storagePath . md5($key) . '.json';
    }

    /**
     * Get data from storage
     */
    private function getData(string $key): array
    {
        $file = $this->getStoragePath($key);

        if (!file_exists($file)) {
            return [];
        }

        $content = file_get_contents($file);
        if ($content === false) {
            return [];
        }

        $data = json_decode($content, true);
        return $data ?? [];
    }

    /**
     * Save data to storage
     */
    private function saveData(string $key, array $data): void
    {
        $file = $this->getStoragePath($key);
        $content = json_encode($data, JSON_PRETTY_PRINT);

        file_put_contents($file, $content, LOCK_EX);
    }

    /**
     * Get attempts count
     */
    private function getAttempts(string $key): int
    {
        $data = $this->getData($key);
        return $data['attempts'] ?? 0;
    }

    /**
     * Increment attempts
     */
    private function incrementAttempts(string $key): void
    {
        $data = $this->getData($key);
        $data['attempts'] = ($data['attempts'] ?? 0) + 1;
        $data['last_attempt'] = time();
        $this->saveData($key, $data);
    }

    /**
     * Reset attempts
     */
    private function resetAttempts(string $key): void
    {
        $data = $this->getData($key);
        $data['attempts'] = 0;
        $data['window_start'] = time();
        $this->saveData($key, $data);
    }

    /**
     * Get window start time
     */
    private function getWindowStart(string $key): int
    {
        $data = $this->getData($key);
        return $data['window_start'] ?? 0;
    }

    /**
     * Check if in new window
     */
    private function isNewWindow(int $windowStart): bool
    {
        return (time() - $windowStart) >= $this->config['rate_limit_window'];
    }

    /**
     * Get failures count
     */
    private function getFailures(string $key): int
    {
        $data = $this->getData($key);
        return $data['failures'] ?? 0;
    }

    /**
     * Set failures count
     */
    private function setFailures(string $key, int $failures): void
    {
        $data = $this->getData($key);
        $data['failures'] = $failures;
        $this->saveData($key, $data);
    }

    /**
     * Reset failures
     */
    private function resetFailures(string $key): void
    {
        $data = $this->getData($key);
        $data['failures'] = 0;
        unset($data['lock_until']);
        $this->saveData($key, $data);
    }

    /**
     * Get last failure time
     */
    private function getLastFailure(string $key): int
    {
        $data = $this->getData($key);
        return $data['last_failure'] ?? 0;
    }

    /**
     * Set last failure time
     */
    private function setLastFailure(string $key, int $time): void
    {
        $data = $this->getData($key);
        $data['last_failure'] = $time;

        // Lock account if too many failures
        if (($data['failures'] ?? 0) >= $this->config['max_login_attempts']) {
            $data['lock_until'] = time() + $this->config['lockout_time'];
        }

        $this->saveData($key, $data);
    }

    /**
     * Check if locked
     */
    private function isLocked(string $key): bool
    {
        $lockUntil = $this->getLockUntil($key);
        return $lockUntil > time();
    }

    /**
     * Get lock until time
     */
    private function getLockUntil(string $key): int
    {
        $data = $this->getData($key);
        return $data['lock_until'] ?? 0;
    }

    /**
     * Clean old entries
     */
    public function cleanOldEntries(int $maxAge = 86400): int
    {
        $files = glob($this->storagePath . '*.json');
        $cleaned = 0;

        foreach ($files as $file) {
            $mtime = filemtime($file);
            if (time() - $mtime > $maxAge) {
                unlink($file);
                $cleaned++;
            }
        }

        return $cleaned;
    }

    /**
     * Get statistics
     */
    public function getStats(): array
    {
        $files = glob($this->storagePath . '*.json');
        $totalEntries = count($files);
        $lockedAccounts = 0;
        $highFailureAccounts = 0;

        foreach ($files as $file) {
            $data = json_decode(file_get_contents($file), true) ?? [];

            if (isset($data['lock_until']) && $data['lock_until'] > time()) {
                $lockedAccounts++;
            }

            if (isset($data['failures']) && $data['failures'] >= 3) {
                $highFailureAccounts++;
            }
        }

        return [
            'total_entries' => $totalEntries,
            'locked_accounts' => $lockedAccounts,
            'high_failure_accounts' => $highFailureAccounts,
            'storage_path' => $this->storagePath,
            'rate_limit_requests' => $this->config['rate_limit_requests'],
            'rate_limit_window' => $this->config['rate_limit_window']
        ];
    }
}