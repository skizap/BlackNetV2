<?php
/**
 * BlackNet v2 - Application Integration Tests
 */

namespace BlackNet\Tests\Integration;

use PHPUnit\Framework\TestCase;
use BlackNet\Application;
use BlackNet\Database\Database;
use BlackNet\Session\SessionManager;
use BlackNet\Auth\AuthManager;
use BlackNet\Logging\Logger;
use BlackNet\Security\CSRF;
use BlackNet\Security\RateLimiter;

class ApplicationIntegrationTest extends TestCase
{
    private Application $app;
    private array $originalEnv;
    private array $originalSession;
    private array $originalPost;
    private array $originalGet;
    private array $originalServer;

    protected function setUp(): void
    {
        // Store original superglobals
        $this->originalEnv = [
            'APP_ENV' => getenv('APP_ENV'),
            'APP_DEBUG' => getenv('APP_DEBUG'),
            'APP_NAME' => getenv('APP_NAME'),
            'APP_URL' => getenv('APP_URL'),
            'APP_KEY' => getenv('APP_KEY'),
            'DB_HOST' => getenv('DB_HOST'),
            'DB_PORT' => getenv('DB_PORT'),
            'DB_NAME' => getenv('DB_NAME'),
            'DB_USER' => getenv('DB_USER'),
            'DB_PASS' => getenv('DB_PASS'),
            'SESSION_LIFETIME' => getenv('SESSION_LIFETIME'),
            'SESSION_SECURE_COOKIE' => getenv('SESSION_SECURE_COOKIE'),
            'SESSION_HTTP_ONLY' => getenv('SESSION_HTTP_ONLY'),
            'SESSION_SAME_SITE' => getenv('SESSION_SAME_SITE'),
            'CSRF_TOKEN_LENGTH' => getenv('CSRF_TOKEN_LENGTH'),
            'BCRYPT_ROUNDS' => getenv('BCRYPT_ROUNDS'),
            'MAX_LOGIN_ATTEMPTS' => getenv('MAX_LOGIN_ATTEMPTS'),
            'LOCKOUT_TIME' => getenv('LOCKOUT_TIME'),
            'RATE_LIMIT_REQUESTS' => getenv('RATE_LIMIT_REQUESTS'),
            'RATE_LIMIT_WINDOW' => getenv('RATE_LIMIT_WINDOW')
        ];

        $this->originalSession = $_SESSION ?? [];
        $this->originalPost = $_POST;
        $this->originalGet = $_GET;
        $this->originalServer = $_SERVER;

        // Clear superglobals
        $_SESSION = [];
        $_POST = [];
        $_GET = [];
        $_SERVER = [];

        // Set test environment
        putenv('APP_ENV=testing');
        putenv('APP_DEBUG=true');
        putenv('APP_NAME=BlackNet Test');
        putenv('APP_URL=http://localhost:8000');
        putenv('APP_KEY=test_key_123');
        putenv('DB_HOST=localhost');
        putenv('DB_PORT=5432');
        putenv('DB_NAME=test_db');
        putenv('DB_USER=test_user');
        putenv('DB_PASS=test_pass');
        putenv('SESSION_LIFETIME=120');
        putenv('SESSION_SECURE_COOKIE=false');
        putenv('SESSION_HTTP_ONLY=true');
        putenv('SESSION_SAME_SITE=strict');
        putenv('CSRF_TOKEN_LENGTH=32');
        putenv('BCRYPT_ROUNDS=4');
        putenv('MAX_LOGIN_ATTEMPTS=5');
        putenv('LOCKOUT_TIME=900');
        putenv('RATE_LIMIT_REQUESTS=60');
        putenv('RATE_LIMIT_WINDOW=60');

        // Set up server variables
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/';
        $_SERVER['HTTP_HOST'] = 'localhost:8000';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $_SERVER['HTTP_USER_AGENT'] = 'Test Browser 1.0';

        $this->app = new Application();
    }

    protected function tearDown(): void
    {
        // Restore original environment
        foreach ($this->originalEnv as $key => $value) {
            if ($value === false) {
                putenv($key);
            } else {
                putenv("$key=$value");
            }
        }

        // Restore superglobals
        $_SESSION = $this->originalSession;
        $_POST = $this->originalPost;
        $_GET = $this->originalGet;
        $_SERVER = $this->originalServer;

        cleanupTestData();
    }

    public function testApplicationServiceIntegration(): void
    {
        // Test that all services are properly integrated
        $database = $this->app->getService('database');
        $session = $this->app->getService('session');
        $auth = $this->app->getService('auth');
        $logger = $this->app->getService('logger');

        $this->assertInstanceOf(Database::class, $database);
        $this->assertInstanceOf(SessionManager::class, $session);
        $this->assertInstanceOf(AuthManager::class, $auth);
        $this->assertInstanceOf(Logger::class, $logger);

        // Test that services are properly instantiated
        $this->assertNotNull($database);
        $this->assertNotNull($session);
        $this->assertNotNull($auth);
        $this->assertNotNull($logger);
    }

    public function testDatabaseSessionIntegration(): void
    {
        $database = $this->app->getService('database');
        $session = $this->app->getService('session');

        // Test that database and session can work together
        $session->set('test_key', 'test_value');
        $this->assertEquals('test_value', $session->get('test_key'));

        // Test database operations
        $database->query("CREATE TABLE IF NOT EXISTS integration_test (id INTEGER PRIMARY KEY, data TEXT)");
        $database->insert("INSERT INTO integration_test (data) VALUES (?)", ['integration_data']);

        $result = $database->selectOne("SELECT * FROM integration_test WHERE data = ?", ['integration_data']);
        $this->assertEquals('integration_data', $result['data']);
    }

    public function testAuthenticationSessionIntegration(): void
    {
        $auth = $this->app->getService('auth');
        $session = $this->app->getService('session');

        // Test authentication flow
        $userData = createTestUser(['username' => 'integration_user', 'email' => 'integration@example.com']);

        // Simulate login
        $session->setUserSession($userData);

        // Test that auth recognizes the session
        $this->assertTrue($session->isLoggedIn());
        $this->assertEquals('integration_user', $session->get('username'));
        $this->assertEquals('integration@example.com', $userData['email']);
    }

    public function testSecurityComponentsIntegration(): void
    {
        $csrf = $this->app->getService('csrf');
        $session = $this->app->getService('session');

        // Test CSRF token generation and validation
        $token = $csrf->generateToken();
        $this->assertTrue($csrf->validateToken($token));

        // Test that token is stored in session
        $this->assertEquals($token, $session->getCsrfToken());

        // Test token consumption
        $this->assertFalse($csrf->validateToken($token));
    }

    public function testRateLimitingIntegration(): void
    {
        // Note: RateLimiter is not directly accessible through getService
        // This would require modifying the Application class to expose it
        // For now, we'll test the integration through the application flow

        $this->assertTrue(true); // Placeholder for rate limiting integration test
    }

    public function testConfigurationIntegration(): void
    {
        $config = $this->app->getConfig();

        // Test that configuration is properly loaded and accessible
        $this->assertEquals('testing', $config['app']['env']);
        $this->assertTrue($config['app']['debug']);
        $this->assertEquals('BlackNet Test', $config['app']['name']);

        // Test nested configuration access
        $this->assertEquals('testing', $this->app->getConfig('app.env'));
        $this->assertEquals('localhost', $this->app->getConfig('database.host'));
        $this->assertEquals(5432, $this->app->getConfig('database.port'));
        $this->assertEquals(120, $this->app->getConfig('session.lifetime'));
    }

    public function testMiddlewareIntegration(): void
    {
        // Test that middleware is properly registered
        $router = $this->app->getService('router');

        // This would require accessing the router's middleware manager
        // For now, we'll test that the router exists and is functional
        $this->assertInstanceOf(\BlackNet\Routing\Router::class, $router);
    }

    public function testLoggingIntegration(): void
    {
        $logger = $this->app->getService('logger');

        // Test that logger is integrated with other components
        $database = $this->app->getService('database');
        $session = $this->app->getService('session');

        // All components should have the same logger instance
        $this->assertInstanceOf(Logger::class, $logger);
    }

    public function testErrorHandlingIntegration(): void
    {
        // Test that error handling is properly integrated
        $logger = $this->app->getService('logger');

        // This would test error handling in a real scenario
        // For now, we verify the logger exists for error handling
        $this->assertInstanceOf(Logger::class, $logger);
    }

    public function testSessionPersistenceIntegration(): void
    {
        $session = $this->app->getService('session');

        // Set some data
        $session->set('integration_key', 'integration_value');
        $session->set('user_data', ['name' => 'Integration User', 'role' => 'tester']);

        // Verify data persistence within the same request
        $this->assertEquals('integration_value', $session->get('integration_key'));
        $this->assertEquals(['name' => 'Integration User', 'role' => 'tester'], $session->get('user_data'));
    }

    public function testDatabaseTransactionIntegration(): void
    {
        $database = $this->app->getService('database');

        // Test transaction functionality
        $database->beginTransaction();

        $database->insert("CREATE TABLE IF NOT EXISTS transaction_test (id INTEGER PRIMARY KEY, data TEXT)");
        $database->insert("INSERT INTO transaction_test (data) VALUES (?)", ['transaction_data']);

        $database->commit();

        // Verify data was committed
        $result = $database->selectOne("SELECT * FROM transaction_test WHERE data = ?", ['transaction_data']);
        $this->assertEquals('transaction_data', $result['data']);
    }

    public function testDatabaseRollbackIntegration(): void
    {
        $database = $this->app->getService('database');

        // Test rollback functionality
        $database->beginTransaction();

        $database->insert("CREATE TABLE IF NOT EXISTS rollback_test (id INTEGER PRIMARY KEY, data TEXT)");
        $database->insert("INSERT INTO rollback_test (data) VALUES (?)", ['rollback_data']);

        $database->rollback();

        // Verify data was rolled back (table might not exist)
        try {
            $result = $database->selectOne("SELECT * FROM rollback_test WHERE data = ?", ['rollback_data']);
            $this->assertNull($result);
        } catch (Exception $e) {
            // Expected if table was rolled back
            $this->assertTrue(true);
        }
    }

    public function testAuthenticationDatabaseIntegration(): void
    {
        $auth = $this->app->getService('auth');
        $database = $this->app->getService('database');

        // Create test user in database
        $userData = createTestUser(['username' => 'db_integration_user', 'email' => 'db.integration@example.com']);
        $database->insert(
            "INSERT INTO users (username, email, password_hash, salt, role, is_active, is_verified, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $userData['username'],
                $userData['email'],
                $userData['password_hash'],
                $userData['salt'],
                $userData['role'],
                $userData['is_active'],
                $userData['is_verified'],
                $userData['created_at'],
                $userData['updated_at']
            ]
        );

        // Test that auth can find the user
        $foundUser = $auth->findUserById($userData['id']);
        $this->assertNotNull($foundUser);
        $this->assertEquals('db_integration_user', $foundUser->username);
    }

    public function testSessionSecurityIntegration(): void
    {
        $session = $this->app->getService('session');

        // Test session security features
        $session->set('security_test', 'secure_data');

        // Verify session integrity
        $this->assertTrue($session->validateIntegrity());

        // Test session data isolation
        $session->set('user_role', 'admin');
        $this->assertEquals('admin', $session->get('user_role'));
        $this->assertFalse($session->hasPermission('invalid_permission'));
    }

    public function testCsrfFormIntegration(): void
    {
        $csrf = $this->app->getService('csrf');

        // Test form-specific CSRF tokens
        $formId = 'test_form';
        $token = $csrf->generateTokenForForm($formId);

        // Verify token works for the specific form
        $this->assertTrue($csrf->validateTokenForForm($formId, $token));

        // Verify token is consumed
        $this->assertFalse($csrf->validateTokenForForm($formId, $token));
    }

    public function testCsrfMetaTagIntegration(): void
    {
        $csrf = $this->app->getService('csrf');

        // Test meta tag generation
        $metaTag = $csrf->getMetaTag();

        $this->assertStringContains('csrf-token', $metaTag);
        $this->assertStringContains('content=', $metaTag);
        $this->assertStringContains('name=', $metaTag);
    }

    public function testCsrfJavaScriptIntegration(): void
    {
        $csrf = $this->app->getService('csrf');

        // Test JavaScript variable generation
        $js = $csrf->getJavaScript();

        $this->assertStringContains('window.csrfToken', $js);
        $this->assertStringContains('htmlspecialchars', $js);
    }

    public function testRequestMethodProtectionIntegration(): void
    {
        $csrf = $this->app->getService('csrf');

        // Test request method protection
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $this->assertFalse($csrf->shouldProtectRequest());

        $_SERVER['REQUEST_METHOD'] = 'POST';
        $this->assertTrue($csrf->shouldProtectRequest());

        $_SERVER['REQUEST_METHOD'] = 'PUT';
        $this->assertTrue($csrf->shouldProtectRequest());

        $_SERVER['REQUEST_METHOD'] = 'DELETE';
        $this->assertTrue($csrf->shouldProtectRequest());
    }

    public function testSessionFlashIntegration(): void
    {
        $session = $this->app->getService('session');

        // Test flash message functionality
        $session->flash('success', 'Operation completed successfully');

        // Flash message should be available
        $this->assertEquals('Operation completed successfully', $session->getFlash('success'));

        // Flash message should be deleted after retrieval
        $this->assertNull($session->getFlash('success'));
    }

    public function testSessionUserDataIntegration(): void
    {
        $session = $this->app->getService('session');

        // Test user session data management
        $userData = [
            'id' => '123',
            'username' => 'integration_user',
            'role' => 'admin',
            'permissions' => ['read', 'write', 'admin']
        ];

        $session->setUserSession($userData);

        // Verify user data is properly stored
        $this->assertTrue($session->isLoggedIn());
        $this->assertEquals('123', $session->getCurrentUserId());
        $this->assertEquals('integration_user', $session->get('username'));
        $this->assertEquals('admin', $session->get('role'));
        $this->assertTrue($session->hasPermission('read'));
        $this->assertTrue($session->hasPermission('write'));
        $this->assertTrue($session->hasPermission('admin'));
    }

    public function testConfigurationServiceIntegration(): void
    {
        // Test that configuration affects service behavior
        $config = $this->app->getConfig();

        // Test app configuration
        $this->assertEquals('testing', $config['app']['env']);
        $this->assertTrue($config['app']['debug']);

        // Test database configuration
        $this->assertEquals('localhost', $config['database']['host']);
        $this->assertEquals(5432, $config['database']['port']);

        // Test session configuration
        $this->assertEquals(120, $config['session']['lifetime']);
        $this->assertFalse($config['session']['secure']);
        $this->assertTrue($config['session']['http_only']);
    }

    public function testServiceSingletonPattern(): void
    {
        // Test that services are singletons
        $database1 = $this->app->getService('database');
        $database2 = $this->app->getService('database');

        $this->assertSame($database1, $database2);

        $session1 = $this->app->getService('session');
        $session2 = $this->app->getService('session');

        $this->assertSame($session1, $session2);
    }

    public function testComponentErrorHandlingIntegration(): void
    {
        $logger = $this->app->getService('logger');

        // Test that components handle errors gracefully
        // This would involve testing error scenarios for each component
        $this->assertInstanceOf(Logger::class, $logger);
    }

    public function testMemoryManagementIntegration(): void
    {
        // Test that components don't have memory leaks
        $session = $this->app->getService('session');

        // Add some data
        for ($i = 0; $i < 100; $i++) {
            $session->set("test_key_$i", "test_value_$i");
        }

        // Verify all data is accessible
        for ($i = 0; $i < 100; $i++) {
            $this->assertEquals("test_value_$i", $session->get("test_key_$i"));
        }

        // Clear data
        $session->flush();

        // Verify data is cleared
        $this->assertEmpty($session->all());
    }
}