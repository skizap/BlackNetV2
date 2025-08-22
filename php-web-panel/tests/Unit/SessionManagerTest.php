<?php
/**
 * BlackNet v2 - Session Manager Unit Tests
 */

namespace BlackNet\Tests\Unit;

use PHPUnit\Framework\TestCase;
use BlackNet\Session\SessionManager;
use BlackNet\Logging\Logger;
use BlackNet\Security\KeyManager;
use BlackNet\Security\DatabaseEncryption;
use Exception;

class SessionManagerTest extends TestCase
{
    private SessionManager $sessionManager;
    private Logger $logger;
    private array $config;
    private array $originalSession;
    private array $originalServer;

    protected function setUp(): void
    {
        // Store original superglobals
        $this->originalSession = $_SESSION ?? [];
        $this->originalServer = $_SERVER;

        // Clear session
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        $_SESSION = [];

        // Set up test server variables
        $_SERVER['HTTP_USER_AGENT'] = 'Test Browser 1.0';
        $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'en-US,en;q=0.9';
        $_SERVER['HTTP_ACCEPT_ENCODING'] = 'gzip, deflate';
        $_SERVER['REMOTE_ADDR'] = '192.168.1.100';
        $_SERVER['HTTP_DNT'] = '1';

        // Create mock logger
        $this->logger = $this->createMock(Logger::class);

        // Test configuration
        $this->config = [
            'lifetime' => 60,
            'secure' => false,
            'http_only' => true,
            'same_site' => 'Strict',
            'enable_encryption' => false,
            'enable_database_storage' => false,
            'ip_check' => true,
            'user_agent_check' => true,
            'regenerate_probability' => 10,
            'max_sessions_per_user' => 5
        ];

        // Create session manager
        $this->sessionManager = new SessionManager($this->config, $this->logger);
    }

    protected function tearDown(): void
    {
        // Restore original superglobals
        $_SESSION = $this->originalSession;
        $_SERVER = $this->originalServer;

        // Clean up session
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }

        cleanupTestData();
    }

    public function testSessionInitialization(): void
    {
        $this->assertInstanceOf(SessionManager::class, $this->sessionManager);
        $this->assertNotEmpty($this->sessionManager->getId());
        $this->assertTrue($this->sessionManager->has('__fingerprint'));
    }

    public function testSessionSetAndGet(): void
    {
        $this->sessionManager->set('test_key', 'test_value');
        $this->assertEquals('test_value', $this->sessionManager->get('test_key'));
        $this->assertTrue($this->sessionManager->has('test_key'));
    }

    public function testSessionGetWithDefault(): void
    {
        $this->assertEquals('default_value', $this->sessionManager->get('nonexistent_key', 'default_value'));
        $this->assertNull($this->sessionManager->get('nonexistent_key'));
    }

    public function testSessionDelete(): void
    {
        $this->sessionManager->set('delete_key', 'delete_value');
        $this->assertTrue($this->sessionManager->has('delete_key'));

        $this->sessionManager->delete('delete_key');
        $this->assertFalse($this->sessionManager->has('delete_key'));
        $this->assertNull($this->sessionManager->get('delete_key'));
    }

    public function testSessionAll(): void
    {
        $this->sessionManager->set('key1', 'value1');
        $this->sessionManager->set('key2', 'value2');

        $all = $this->sessionManager->all();

        $this->assertIsArray($all);
        $this->assertArrayHasKey('key1', $all);
        $this->assertArrayHasKey('key2', $all);
        $this->assertEquals('value1', $all['key1']);
        $this->assertEquals('value2', $all['key2']);
    }

    public function testSessionFlush(): void
    {
        $this->sessionManager->set('flush_key', 'flush_value');
        $this->assertTrue($this->sessionManager->has('flush_key'));

        $this->sessionManager->flush();

        $this->assertFalse($this->sessionManager->has('flush_key'));
        $this->assertEmpty($this->sessionManager->all());
    }

    public function testSessionRegenerate(): void
    {
        $oldId = $this->sessionManager->getId();
        $this->sessionManager->set('regenerate_key', 'regenerate_value');

        $this->sessionManager->regenerate();

        $newId = $this->sessionManager->getId();

        $this->assertNotEquals($oldId, $newId);
        $this->assertEquals('regenerate_value', $this->sessionManager->get('regenerate_key'));
    }

    public function testFlashMessages(): void
    {
        $this->sessionManager->flash('success', 'Operation completed successfully');

        // Flash message should be available
        $this->assertEquals('Operation completed successfully', $this->sessionManager->getFlash('success'));

        // Flash message should be deleted after retrieval
        $this->assertNull($this->sessionManager->getFlash('success'));
        $this->assertFalse($this->sessionManager->has('__flash_success'));
    }

    public function testCsrfToken(): void
    {
        $token = 'test_csrf_token_123';
        $this->sessionManager->setCsrfToken($token);

        $this->assertEquals($token, $this->sessionManager->getCsrfToken());
        $this->assertTrue($this->sessionManager->has('__csrf_token'));
    }

    public function testUserSessionData(): void
    {
        $userData = [
            'id' => '123',
            'username' => 'testuser',
            'role' => 'admin',
            'permissions' => ['read', 'write', 'admin']
        ];

        $this->sessionManager->setUserSession($userData);

        $this->assertTrue($this->sessionManager->isLoggedIn());
        $this->assertEquals('123', $this->sessionManager->getCurrentUserId());
        $this->assertTrue($this->sessionManager->hasRole('admin'));
        $this->assertTrue($this->sessionManager->hasPermission('read'));
        $this->assertTrue($this->sessionManager->hasPermission('write'));
        $this->assertTrue($this->sessionManager->hasPermission('admin'));
        $this->assertFalse($this->sessionManager->hasPermission('delete'));
    }

    public function testIsLoggedIn(): void
    {
        $this->assertFalse($this->sessionManager->isLoggedIn());

        $this->sessionManager->set('user_id', '123');
        $this->assertTrue($this->sessionManager->isLoggedIn());

        $this->sessionManager->delete('user_id');
        $this->assertFalse($this->sessionManager->isLoggedIn());
    }

    public function testGetCurrentUser(): void
    {
        $userData = [
            'id' => '123',
            'username' => 'testuser',
            'role' => 'user',
            'permissions' => ['read']
        ];

        $this->sessionManager->setUserSession($userData);

        $currentUser = $this->sessionManager->getCurrentUser();

        $this->assertIsArray($currentUser);
        $this->assertEquals('123', $currentUser['id']);
        $this->assertEquals('testuser', $currentUser['username']);
        $this->assertEquals('user', $currentUser['role']);
        $this->assertEquals(['read'], $currentUser['permissions']);
        $this->assertArrayHasKey('login_time', $currentUser);
    }

    public function testHasPermission(): void
    {
        $this->sessionManager->set('permissions', ['read', 'write', 'execute']);

        $this->assertTrue($this->sessionManager->hasPermission('read'));
        $this->assertTrue($this->sessionManager->hasPermission('write'));
        $this->assertTrue($this->sessionManager->hasPermission('execute'));
        $this->assertFalse($this->sessionManager->hasPermission('delete'));
        $this->assertFalse($this->sessionManager->hasPermission('admin'));
    }

    public function testHasRole(): void
    {
        $this->sessionManager->set('role', 'admin');

        $this->assertTrue($this->sessionManager->hasRole('admin'));
        $this->assertFalse($this->sessionManager->hasRole('user'));
        $this->assertFalse($this->sessionManager->hasRole('moderator'));
    }

    public function testSessionFingerprintGeneration(): void
    {
        $fingerprint1 = $this->sessionManager->get('__fingerprint');
        $this->assertNotEmpty($fingerprint1);

        // Create new session manager with same server vars
        $newSessionManager = new SessionManager($this->config, $this->logger);
        $fingerprint2 = $newSessionManager->get('__fingerprint');

        // Fingerprints should be the same for identical client data
        $this->assertEquals($fingerprint1, $fingerprint2);
    }

    public function testSessionFingerprintChangeWithDifferentUserAgent(): void
    {
        $fingerprint1 = $this->sessionManager->get('__fingerprint');

        // Change user agent
        $_SERVER['HTTP_USER_AGENT'] = 'Different Browser 2.0';

        $newSessionManager = new SessionManager($this->config, $this->logger);
        $fingerprint2 = $newSessionManager->get('__fingerprint');

        // Fingerprints should be different
        $this->assertNotEquals($fingerprint1, $fingerprint2);
    }

    public function testSessionFingerprintChangeWithDifferentIp(): void
    {
        $fingerprint1 = $this->sessionManager->get('__fingerprint');

        // Change IP address
        $_SERVER['REMOTE_ADDR'] = '192.168.1.101';

        $newSessionManager = new SessionManager($this->config, $this->logger);
        $fingerprint2 = $newSessionManager->get('__fingerprint');

        // Fingerprints should be different
        $this->assertNotEquals($fingerprint1, $fingerprint2);
    }

    public function testSessionStats(): void
    {
        $stats = $this->sessionManager->getStats();

        $this->assertIsArray($stats);
        $this->assertArrayHasKey('id', $stats);
        $this->assertArrayHasKey('name', $stats);
        $this->assertArrayHasKey('status', $stats);
        $this->assertArrayHasKey('started', $stats);
        $this->assertArrayHasKey('data_count', $stats);
        $this->assertArrayHasKey('encryption_enabled', $stats);
        $this->assertArrayHasKey('database_storage', $stats);

        $this->assertEquals('BLACKNET_SESSION', $stats['name']);
        $this->assertTrue($stats['started']);
        $this->assertFalse($stats['encryption_enabled']);
        $this->assertFalse($stats['database_storage']);
    }

    public function testSessionDataTypes(): void
    {
        // Test various data types
        $this->sessionManager->set('string_value', 'hello world');
        $this->sessionManager->set('int_value', 42);
        $this->sessionManager->set('float_value', 3.14);
        $this->sessionManager->set('bool_value', true);
        $this->sessionManager->set('array_value', ['a', 'b', 'c']);
        $this->sessionManager->set('object_value', (object)['prop' => 'value']);

        $this->assertEquals('hello world', $this->sessionManager->get('string_value'));
        $this->assertEquals(42, $this->sessionManager->get('int_value'));
        $this->assertEquals(3.14, $this->sessionManager->get('float_value'));
        $this->assertTrue($this->sessionManager->get('bool_value'));
        $this->assertEquals(['a', 'b', 'c'], $this->sessionManager->get('array_value'));
        $this->assertEquals((object)['prop' => 'value'], $this->sessionManager->get('object_value'));
    }

    public function testSessionKeyValidation(): void
    {
        // Test valid keys
        $validKeys = ['user_id', 'username', 'permissions', 'csrf_token'];
        foreach ($validKeys as $key) {
            $this->sessionManager->set($key, 'test_value');
            $this->assertEquals('test_value', $this->sessionManager->get($key));
        }

        // Test keys with special characters
        $this->sessionManager->set('key-with-dashes', 'value1');
        $this->sessionManager->set('key_with_underscores', 'value2');
        $this->sessionManager->set('keyWithCamelCase', 'value3');

        $this->assertEquals('value1', $this->sessionManager->get('key-with-dashes'));
        $this->assertEquals('value2', $this->sessionManager->get('key_with_underscores'));
        $this->assertEquals('value3', $this->sessionManager->get('keyWithCamelCase'));
    }

    public function testSessionDataPersistence(): void
    {
        // Set some data
        $this->sessionManager->set('persistent_key', 'persistent_value');
        $this->sessionManager->set('user_data', ['name' => 'test', 'role' => 'admin']);

        // Simulate session continuation (same session ID)
        $sessionId = $this->sessionManager->getId();

        // Create new session manager instance (simulating page reload)
        $newSessionManager = new SessionManager($this->config, $this->logger);

        // Data should persist
        $this->assertEquals('persistent_value', $newSessionManager->get('persistent_key'));
        $this->assertEquals(['name' => 'test', 'role' => 'admin'], $newSessionManager->get('user_data'));
    }

    public function testSessionDataIsolation(): void
    {
        // Set data in first session
        $this->sessionManager->set('isolation_key', 'value1');

        // Create new session manager (new session)
        $newConfig = $this->config;
        $newConfig['lifetime'] = 30; // Different config to force new session
        $newSessionManager = new SessionManager($newConfig, $this->logger);

        // Data should not be shared between sessions
        $this->assertEquals('value1', $this->sessionManager->get('isolation_key'));
        $this->assertNull($newSessionManager->get('isolation_key'));
    }

    public function testSessionWithLongKeys(): void
    {
        $longKey = str_repeat('a', 100);
        $longValue = str_repeat('b', 1000);

        $this->sessionManager->set($longKey, $longValue);

        $this->assertEquals($longValue, $this->sessionManager->get($longKey));
    }

    public function testSessionWithSpecialCharactersInValues(): void
    {
        $specialValue = 'Value with special chars: éñüñ 中文 русский עברית';
        $this->sessionManager->set('special_value', $specialValue);

        $this->assertEquals($specialValue, $this->sessionManager->get('special_value'));
    }

    public function testSessionMemoryUsage(): void
    {
        // Add many session variables
        for ($i = 0; $i < 100; $i++) {
            $this->sessionManager->set("key_{$i}", "value_{$i}_" . str_repeat('x', 100));
        }

        // All values should be retrievable
        for ($i = 0; $i < 100; $i++) {
            $this->assertEquals("value_{$i}_" . str_repeat('x', 100), $this->sessionManager->get("key_{$i}"));
        }

        $stats = $this->sessionManager->getStats();
        $this->assertEquals(100, $stats['data_count']);
    }

    public function testSessionHandlerMethods(): void
    {
        // Test session handler methods
        $this->assertTrue($this->sessionManager->open('/tmp', 'test_session'));
        $this->assertTrue($this->sessionManager->close());

        // Test write/read cycle
        $testData = 'test session data';
        $sessionId = $this->sessionManager->getId();

        $this->assertTrue($this->sessionManager->write($sessionId, $testData));
        $this->assertEquals($testData, $this->sessionManager->read($sessionId));
    }

    public function testSessionGarbageCollection(): void
    {
        // Test GC method
        $result = $this->sessionManager->gc(3600); // 1 hour
        $this->assertIsInt($result);
        $this->assertGreaterThanOrEqual(0, $result);
    }

    public function testSessionDestroy(): void
    {
        $sessionId = $this->sessionManager->getId();
        $this->sessionManager->set('destroy_test', 'value');

        $this->assertTrue($this->sessionManager->has('destroy_test'));

        // Destroy session
        $this->assertTrue($this->sessionManager->destroy($sessionId));

        // Data should be gone
        $this->assertFalse($this->sessionManager->has('destroy_test'));
    }

    public function testSessionIntegrityValidation(): void
    {
        // Test with valid session
        $this->assertTrue($this->sessionManager->validateIntegrity());

        // Test with tampered session data
        $_SESSION['__session_data']['tampered'] = 'hacked_value';

        // Should still validate (basic validation)
        $this->assertTrue($this->sessionManager->validateIntegrity());
    }

    public function testSessionConfiguration(): void
    {
        // Test that session configuration is applied
        $this->assertEquals('BLACKNET_SESSION', session_name());
        $this->assertEquals(3600, (int)ini_get('session.cookie_lifetime')); // 60 minutes
        $this->assertEquals('1', ini_get('session.cookie_httponly'));
        $this->assertEquals('Strict', ini_get('session.cookie_samesite'));
        $this->assertEquals('1', ini_get('session.use_strict_mode'));
    }

    public function testSessionWithEncryptionDisabled(): void
    {
        // Test that data is stored in plain text when encryption is disabled
        $this->sessionManager->set('plain_text', 'visible_value');

        // Data should be accessible
        $this->assertEquals('visible_value', $this->sessionManager->get('plain_text'));
    }

    public function testSessionClientIpDetection(): void
    {
        // Test with standard REMOTE_ADDR
        $_SERVER['REMOTE_ADDR'] = '192.168.1.100';
        $sessionManager = new SessionManager($this->config, $this->logger);

        // Should store client IP
        $this->assertEquals('192.168.1.100', $sessionManager->get('client_ip'));
    }

    public function testSessionClientIpWithProxyHeaders(): void
    {
        // Test with X-Forwarded-For header
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '203.0.113.195, 192.168.1.100';
        $_SERVER['REMOTE_ADDR'] = '192.168.1.1';

        $sessionManager = new SessionManager($this->config, $this->logger);

        // Should use first IP from X-Forwarded-For
        $this->assertEquals('203.0.113.195', $sessionManager->get('client_ip'));
    }

    public function testSessionUserAgentStorage(): void
    {
        $expectedUa = 'Test Browser 1.0';
        $_SERVER['HTTP_USER_AGENT'] = $expectedUa;

        $sessionManager = new SessionManager($this->config, $this->logger);

        // Should store user agent
        $this->assertEquals($expectedUa, $sessionManager->get('user_agent'));
    }

    public function testSessionWithMissingServerVariables(): void
    {
        // Clear server variables
        unset($_SERVER['HTTP_USER_AGENT']);
        unset($_SERVER['HTTP_ACCEPT_LANGUAGE']);
        unset($_SERVER['HTTP_ACCEPT_ENCODING']);
        unset($_SERVER['REMOTE_ADDR']);
        unset($_SERVER['HTTP_DNT']);

        $sessionManager = new SessionManager($this->config, $this->logger);

        // Should handle missing variables gracefully
        $this->assertEquals('unknown', $sessionManager->get('client_ip'));
        $this->assertEquals('unknown', $sessionManager->get('user_agent'));
    }
}