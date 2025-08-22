<?php
/**
 * BlackNet v2 - Rate Limiter Unit Tests
 */

namespace BlackNet\Tests\Unit;

use PHPUnit\Framework\TestCase;
use BlackNet\Security\RateLimiter;
use BlackNet\Logging\Logger;

class RateLimiterTest extends TestCase
{
    private RateLimiter $rateLimiter;
    private Logger $logger;
    private array $config;
    private string $tempDir;
    private array $originalServer;

    protected function setUp(): void
    {
        // Store original server variables
        $this->originalServer = $_SERVER;

        // Set up test server variables
        $_SERVER['REMOTE_ADDR'] = '192.168.1.100';
        $_SERVER['HTTP_USER_AGENT'] = 'Test Browser 1.0';

        // Create temporary directory for storage
        $this->tempDir = sys_get_temp_dir() . '/ratelimit_test_' . uniqid();
        mkdir($this->tempDir, 0755, true);

        // Create mock logger
        $this->logger = $this->createMock(Logger::class);

        // Test configuration
        $this->config = [
            'rate_limit_requests' => 5,
            'rate_limit_window' => 60, // 1 minute
            'max_login_attempts' => 3,
            'lockout_time' => 300 // 5 minutes
        ];

        // Create rate limiter with custom storage path
        $this->rateLimiter = new RateLimiter($this->config, $this->logger);
        // Override storage path for testing
        $reflection = new \ReflectionClass($this->rateLimiter);
        $storagePathProperty = $reflection->getProperty('storagePath');
        $storagePathProperty->setAccessible(true);
        $storagePathProperty->setValue($this->rateLimiter, $this->tempDir . '/');
    }

    protected function tearDown(): void
    {
        // Restore original server variables
        $_SERVER = $this->originalServer;

        // Clean up temporary directory
        $this->cleanupTempDir();

        cleanupTestData();
    }

    private function cleanupTempDir(): void
    {
        if (is_dir($this->tempDir)) {
            $files = glob($this->tempDir . '/*');
            foreach ($files as $file) {
                unlink($file);
            }
            rmdir($this->tempDir);
        }
    }

    public function testRateLimitCheckWithinLimit(): void
    {
        $key = 'test_key';

        // Should allow requests within limit
        for ($i = 0; $i < 5; $i++) {
            $this->assertTrue($this->rateLimiter->checkLimit($key));
        }
    }

    public function testRateLimitCheckExceedsLimit(): void
    {
        $key = 'test_key';

        // Use up all attempts
        for ($i = 0; $i < 5; $i++) {
            $this->rateLimiter->checkLimit($key);
        }

        // Next request should be blocked
        $this->assertFalse($this->rateLimiter->checkLimit($key));
    }

    public function testRateLimitResetAfterWindow(): void
    {
        $key = 'test_key';

        // Use up all attempts
        for ($i = 0; $i < 5; $i++) {
            $this->rateLimiter->checkLimit($key);
        }

        // Verify blocked
        $this->assertFalse($this->rateLimiter->checkLimit($key));

        // Simulate time passing (61 seconds to be safe)
        $this->manipulateTime($key, 61);

        // Should allow requests again
        $this->assertTrue($this->rateLimiter->checkLimit($key));
    }

    public function testDefaultKeyGeneration(): void
    {
        $key1 = $this->rateLimiter->checkLimit();
        $key2 = $this->rateLimiter->checkLimit();

        // Both should succeed (using same default key)
        $this->assertTrue($key1);
        $this->assertTrue($key2);
    }

    public function testBruteForceKeyGeneration(): void
    {
        $identifier = 'test@example.com';
        $key = $this->rateLimiter->getBruteForceKey($identifier);

        $this->assertIsString($key);
        $this->assertStringStartsWith('bruteforce:', $key);
        $this->assertNotEmpty($key);
    }

    public function testBruteForceProtection(): void
    {
        $key = 'bruteforce_test';

        // Should allow initially
        $this->assertTrue($this->rateLimiter->checkBruteForce($key));

        // Record failures
        for ($i = 0; $i < 3; $i++) {
            $this->rateLimiter->recordFailure($key);
        }

        // Should be locked after max attempts
        $this->assertFalse($this->rateLimiter->checkBruteForce($key));
    }

    public function testBruteForceSuccessReset(): void
    {
        $key = 'bruteforce_test';

        // Record some failures
        for ($i = 0; $i < 2; $i++) {
            $this->rateLimiter->recordFailure($key);
        }

        // Record success
        $this->rateLimiter->recordSuccess($key);

        // Should allow again
        $this->assertTrue($this->rateLimiter->checkBruteForce($key));
    }

    public function testRemainingAttempts(): void
    {
        $key = 'test_remaining';

        // Initially should have full limit
        $this->assertEquals(5, $this->rateLimiter->getRemainingAttempts($key));

        // Use some attempts
        for ($i = 0; $i < 3; $i++) {
            $this->rateLimiter->checkLimit($key);
        }

        $this->assertEquals(2, $this->rateLimiter->getRemainingAttempts($key));
    }

    public function testTimeUntilReset(): void
    {
        $key = 'test_reset_time';

        // Use one attempt to initialize window
        $this->rateLimiter->checkLimit($key);

        $timeUntilReset = $this->rateLimiter->getTimeUntilReset($key);

        // Should be close to window time (60 seconds)
        $this->assertGreaterThan(50, $timeUntilReset);
        $this->assertLessThanOrEqual(60, $timeUntilReset);
    }

    public function testLockTimeRemaining(): void
    {
        $key = 'lock_test';

        // Record failures to trigger lock
        for ($i = 0; $i < 3; $i++) {
            $this->rateLimiter->recordFailure($key);
        }

        $lockTime = $this->rateLimiter->getLockTimeRemaining($key);

        // Should be close to lockout time (300 seconds)
        $this->assertGreaterThan(290, $lockTime);
        $this->assertLessThanOrEqual(300, $lockTime);
    }

    public function testCleanOldEntries(): void
    {
        $key1 = 'old_entry_1';
        $key2 = 'old_entry_2';

        // Create some entries
        $this->rateLimiter->checkLimit($key1);
        $this->rateLimiter->checkLimit($key2);

        // Verify files exist
        $this->assertGreaterThan(0, count(glob($this->tempDir . '/*.json')));

        // Clean entries older than 0 seconds (should clean all)
        $cleaned = $this->rateLimiter->cleanOldEntries(0);

        $this->assertGreaterThanOrEqual(2, $cleaned);
    }

    public function testGetStats(): void
    {
        $key1 = 'stats_test_1';
        $key2 = 'stats_test_2';

        // Create some entries
        $this->rateLimiter->checkLimit($key1);
        $this->rateLimiter->checkLimit($key2);

        // Record some failures
        for ($i = 0; $i < 2; $i++) {
            $this->rateLimiter->recordFailure($key1);
        }

        $stats = $this->rateLimiter->getStats();

        $this->assertIsArray($stats);
        $this->assertArrayHasKey('total_entries', $stats);
        $this->assertArrayHasKey('locked_accounts', $stats);
        $this->assertArrayHasKey('high_failure_accounts', $stats);
        $this->assertArrayHasKey('storage_path', $stats);
        $this->assertArrayHasKey('rate_limit_requests', $stats);
        $this->assertArrayHasKey('rate_limit_window', $stats);

        $this->assertEquals(2, $stats['total_entries']);
        $this->assertEquals(5, $stats['rate_limit_requests']);
        $this->assertEquals(60, $stats['rate_limit_window']);
    }

    public function testDifferentKeysIsolation(): void
    {
        $key1 = 'isolation_test_1';
        $key2 = 'isolation_test_2';

        // Use up limit for key1
        for ($i = 0; $i < 5; $i++) {
            $this->rateLimiter->checkLimit($key1);
        }

        // Key1 should be blocked
        $this->assertFalse($this->rateLimiter->checkLimit($key1));

        // Key2 should still work
        $this->assertTrue($this->rateLimiter->checkLimit($key2));
    }

    public function testBruteForceLockExpiration(): void
    {
        $key = 'lock_expiration_test';

        // Record failures to trigger lock
        for ($i = 0; $i < 3; $i++) {
            $this->rateLimiter->recordFailure($key);
        }

        // Should be locked
        $this->assertFalse($this->rateLimiter->checkBruteForce($key));

        // Simulate time passing (301 seconds to be safe)
        $this->manipulateTime($key, 301);

        // Should be unlocked
        $this->assertTrue($this->rateLimiter->checkBruteForce($key));
    }

    public function testErrorHandling(): void
    {
        // Test with invalid storage path
        $reflection = new \ReflectionClass($this->rateLimiter);
        $storagePathProperty = $reflection->getProperty('storagePath');
        $storagePathProperty->setAccessible(true);
        $storagePathProperty->setValue($this->rateLimiter, '/invalid/path/');

        // Should handle errors gracefully and allow requests
        $result = $this->rateLimiter->checkLimit('error_test');
        $this->assertTrue($result); // Should return true on error
    }

    public function testConcurrentAccess(): void
    {
        $key = 'concurrent_test';

        // Simulate concurrent requests
        $results = [];
        for ($i = 0; $i < 10; $i++) {
            $results[] = $this->rateLimiter->checkLimit($key);
        }

        // First 5 should succeed, rest should fail
        $successCount = count(array_filter($results));
        $this->assertEquals(5, $successCount);
    }

    public function testKeyGenerationConsistency(): void
    {
        $identifier = 'consistent@example.com';
        $key1 = $this->rateLimiter->getBruteForceKey($identifier);
        $key2 = $this->rateLimiter->getBruteForceKey($identifier);

        // Same identifier should generate same key
        $this->assertEquals($key1, $key2);
    }

    public function testKeyGenerationUniqueness(): void
    {
        $key1 = $this->rateLimiter->getBruteForceKey('user1@example.com');
        $key2 = $this->rateLimiter->getBruteForceKey('user2@example.com');

        // Different identifiers should generate different keys
        $this->assertNotEquals($key1, $key2);
    }

    public function testRemainingAttemptsAfterReset(): void
    {
        $key = 'reset_test';

        // Use some attempts
        for ($i = 0; $i < 3; $i++) {
            $this->rateLimiter->checkLimit($key);
        }

        $this->assertEquals(2, $this->rateLimiter->getRemainingAttempts($key));

        // Simulate time passing to reset window
        $this->manipulateTime($key, 61);

        // Should have full attempts again
        $this->assertEquals(5, $this->rateLimiter->getRemainingAttempts($key));
    }

    public function testLockTimeRemainingAfterUnlock(): void
    {
        $key = 'unlock_test';

        // Record failures to trigger lock
        for ($i = 0; $i < 3; $i++) {
            $this->rateLimiter->recordFailure($key);
        }

        // Simulate time passing to unlock
        $this->manipulateTime($key, 301);

        $lockTime = $this->rateLimiter->getLockTimeRemaining($key);

        // Should be 0 (unlocked)
        $this->assertEquals(0, $lockTime);
    }

    public function testStatsWithLockedAccounts(): void
    {
        $key1 = 'locked_account_1';
        $key2 = 'locked_account_2';

        // Lock first account
        for ($i = 0; $i < 3; $i++) {
            $this->rateLimiter->recordFailure($key1);
        }

        // Add some attempts to second account (not locked)
        $this->rateLimiter->checkLimit($key2);

        $stats = $this->rateLimiter->getStats();

        $this->assertEquals(1, $stats['locked_accounts']);
        $this->assertEquals(2, $stats['total_entries']);
    }

    public function testStatsWithHighFailureAccounts(): void
    {
        $key1 = 'high_failure_1';
        $key2 = 'high_failure_2';

        // Record 3 failures for first account
        for ($i = 0; $i < 3; $i++) {
            $this->rateLimiter->recordFailure($key1);
        }

        // Record 2 failures for second account
        for ($i = 0; $i < 2; $i++) {
            $this->rateLimiter->recordFailure($key2);
        }

        $stats = $this->rateLimiter->getStats();

        $this->assertEquals(1, $stats['high_failure_accounts']);
        $this->assertEquals(2, $stats['total_entries']);
    }

    /**
     * Helper method to manipulate time for testing
     */
    private function manipulateTime(string $key, int $seconds): void
    {
        $reflection = new \ReflectionClass($this->rateLimiter);
        $method = $reflection->getMethod('getStoragePath');
        $method->setAccessible(true);

        $file = $method->invoke($this->rateLimiter, $key);

        if (file_exists($file)) {
            $data = json_decode(file_get_contents($file), true);
            if (isset($data['window_start'])) {
                $data['window_start'] -= $seconds;
            }
            if (isset($data['lock_until'])) {
                $data['lock_until'] -= $seconds;
            }
            file_put_contents($file, json_encode($data));
        }
    }
}