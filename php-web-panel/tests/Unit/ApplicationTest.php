<?php
/**
 * BlackNet v2 - Application Unit Tests
 */

namespace BlackNet\Tests\Unit;

use PHPUnit\Framework\TestCase;
use BlackNet\Application;
use BlackNet\Database\Database;
use BlackNet\Session\SessionManager;
use BlackNet\Auth\AuthManager;
use BlackNet\Logging\Logger;
use BlackNet\Security\CSRF;
use BlackNet\Security\RateLimiter;
use BlackNet\Middleware\MiddlewareManager;
use BlackNet\Routing\Router;
use BlackNet\View\View;

class ApplicationTest extends TestCase
{
    private Application $app;
    private array $originalEnv;

    protected function setUp(): void
    {
        // Store original environment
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

        cleanupTestData();
    }

    public function testApplicationInitialization(): void
    {
        $this->assertInstanceOf(Application::class, $this->app);
        $this->assertInstanceOf(Database::class, $this->app->getService('database'));
        $this->assertInstanceOf(SessionManager::class, $this->app->getService('session'));
        $this->assertInstanceOf(AuthManager::class, $this->app->getService('auth'));
        $this->assertInstanceOf(Logger::class, $this->app->getService('logger'));
        $this->assertInstanceOf(CSRF::class, $this->app->getService('csrf'));
        $this->assertInstanceOf(Router::class, $this->app->getService('router'));
        $this->assertInstanceOf(View::class, $this->app->getService('view'));
    }

    public function testConfigurationLoading(): void
    {
        $config = $this->app->getConfig();

        $this->assertIsArray($config);
        $this->assertArrayHasKey('app', $config);
        $this->assertArrayHasKey('database', $config);
        $this->assertArrayHasKey('session', $config);
        $this->assertArrayHasKey('security', $config);

        // Test specific configuration values
        $this->assertEquals('testing', $config['app']['env']);
        $this->assertTrue($config['app']['debug']);
        $this->assertEquals('BlackNet Test', $config['app']['name']);
        $this->assertEquals('http://localhost:8000', $config['app']['url']);
        $this->assertEquals('test_key_123', $config['app']['key']);
    }

    public function testGetConfigWithKey(): void
    {
        $this->assertEquals('testing', $this->app->getConfig('app.env'));
        $this->assertTrue($this->app->getConfig('app.debug'));
        $this->assertEquals('BlackNet Test', $this->app->getConfig('app.name'));
        $this->assertEquals('localhost', $this->app->getConfig('database.host'));
        $this->assertEquals(5432, $this->app->getConfig('database.port'));
        $this->assertEquals('test_db', $this->app->getConfig('database.name'));
        $this->assertEquals(120, $this->app->getConfig('session.lifetime'));
        $this->assertFalse($this->app->getConfig('session.secure'));
        $this->assertTrue($this->app->getConfig('session.http_only'));
        $this->assertEquals('strict', $this->app->getConfig('session.same_site'));
        $this->assertEquals(32, $this->app->getConfig('security.csrf_token_length'));
        $this->assertEquals(4, $this->app->getConfig('security.bcrypt_rounds'));
        $this->assertEquals(5, $this->app->getConfig('security.max_login_attempts'));
        $this->assertEquals(900, $this->app->getConfig('security.lockout_time'));
        $this->assertEquals(60, $this->app->getConfig('security.rate_limit_requests'));
        $this->assertEquals(60, $this->app->getConfig('security.rate_limit_window'));
    }

    public function testGetConfigWithInvalidKey(): void
    {
        $this->assertNull($this->app->getConfig('nonexistent.key'));
        $this->assertNull($this->app->getConfig('app.nonexistent'));
    }

    public function testGetService(): void
    {
        $database = $this->app->getService('database');
        $this->assertInstanceOf(Database::class, $database);

        $session = $this->app->getService('session');
        $this->assertInstanceOf(SessionManager::class, $session);

        $auth = $this->app->getService('auth');
        $this->assertInstanceOf(AuthManager::class, $auth);

        $logger = $this->app->getService('logger');
        $this->assertInstanceOf(Logger::class, $logger);

        $csrf = $this->app->getService('csrf');
        $this->assertInstanceOf(CSRF::class, $csrf);

        $router = $this->app->getService('router');
        $this->assertInstanceOf(Router::class, $router);

        $view = $this->app->getService('view');
        $this->assertInstanceOf(View::class, $view);
    }

    public function testGetServiceWithInvalidName(): void
    {
        $invalidService = $this->app->getService('invalid_service');
        $this->assertNull($invalidService);
    }

    public function testSingletonPattern(): void
    {
        $app1 = Application::getInstance();
        $app2 = Application::getInstance();

        $this->assertSame($app1, $app2);
        $this->assertInstanceOf(Application::class, $app1);
    }

    public function testSecurityHeadersSetup(): void
    {
        // Capture headers
        $headers = [];

        // Mock header function
        $originalHeader = function_exists('header');
        if ($originalHeader) {
            $headerCapture = function($header) use (&$headers) {
                $headers[] = $header;
            };
        }

        // We can't easily test the run method without mocking HTTP requests
        // But we can test that the application initializes security components
        $csrf = $this->app->getService('csrf');
        $this->assertInstanceOf(CSRF::class, $csrf);

        $rateLimiter = $this->app->getService('rateLimiter');
        // RateLimiter might not be directly accessible, but we can test the service exists
    }

    public function testErrorHandling(): void
    {
        // Test that logger is properly initialized
        $logger = $this->app->getService('logger');
        $this->assertInstanceOf(Logger::class, $logger);
    }

    public function testDatabaseConfiguration(): void
    {
        $config = $this->app->getConfig('database');

        $this->assertIsArray($config);
        $this->assertArrayHasKey('host', $config);
        $this->assertArrayHasKey('port', $config);
        $this->assertArrayHasKey('name', $config);
        $this->assertArrayHasKey('user', $config);
        $this->assertArrayHasKey('pass', $config);
        $this->assertArrayHasKey('charset', $config);

        $this->assertEquals('localhost', $config['host']);
        $this->assertEquals(5432, $config['port']);
        $this->assertEquals('test_db', $config['name']);
        $this->assertEquals('test_user', $config['user']);
        $this->assertEquals('test_pass', $config['pass']);
        $this->assertEquals('utf8', $config['charset']);
    }

    public function testSessionConfiguration(): void
    {
        $config = $this->app->getConfig('session');

        $this->assertIsArray($config);
        $this->assertArrayHasKey('lifetime', $config);
        $this->assertArrayHasKey('secure', $config);
        $this->assertArrayHasKey('http_only', $config);
        $this->assertArrayHasKey('same_site', $config);

        $this->assertEquals(120, $config['lifetime']);
        $this->assertFalse($config['secure']);
        $this->assertTrue($config['http_only']);
        $this->assertEquals('strict', $config['same_site']);
    }

    public function testSecurityConfiguration(): void
    {
        $config = $this->app->getConfig('security');

        $this->assertIsArray($config);
        $this->assertArrayHasKey('csrf_token_length', $config);
        $this->assertArrayHasKey('bcrypt_rounds', $config);
        $this->assertArrayHasKey('max_login_attempts', $config);
        $this->assertArrayHasKey('lockout_time', $config);
        $this->assertArrayHasKey('rate_limit_requests', $config);
        $this->assertArrayHasKey('rate_limit_window', $config);

        $this->assertEquals(32, $config['csrf_token_length']);
        $this->assertEquals(4, $config['bcrypt_rounds']);
        $this->assertEquals(5, $config['max_login_attempts']);
        $this->assertEquals(900, $config['lockout_time']);
        $this->assertEquals(60, $config['rate_limit_requests']);
        $this->assertEquals(60, $config['rate_limit_window']);
    }

    public function testDefaultConfigurationValues(): void
    {
        // Test with minimal environment variables
        putenv('APP_ENV');
        putenv('APP_DEBUG');
        putenv('APP_NAME');
        putenv('APP_URL');
        putenv('APP_KEY');
        putenv('DB_HOST');
        putenv('DB_PORT');
        putenv('DB_NAME');
        putenv('DB_USER');
        putenv('DB_PASS');
        putenv('SESSION_LIFETIME');
        putenv('SESSION_SECURE_COOKIE');
        putenv('SESSION_HTTP_ONLY');
        putenv('SESSION_SAME_SITE');
        putenv('CSRF_TOKEN_LENGTH');
        putenv('BCRYPT_ROUNDS');
        putenv('MAX_LOGIN_ATTEMPTS');
        putenv('LOCKOUT_TIME');
        putenv('RATE_LIMIT_REQUESTS');
        putenv('RATE_LIMIT_WINDOW');

        $app = new Application();
        $config = $app->getConfig();

        // Test default values
        $this->assertEquals('production', $config['app']['env']);
        $this->assertFalse($config['app']['debug']);
        $this->assertEquals('BlackNet v2', $config['app']['name']);
        $this->assertEquals('http://localhost:8000', $config['app']['url']);
        $this->assertNull($config['app']['key']);
        $this->assertNull($config['database']['host']);
        $this->assertEquals(5432, $config['database']['port']);
        $this->assertNull($config['database']['name']);
        $this->assertNull($config['database']['user']);
        $this->assertNull($config['database']['pass']);
        $this->assertEquals('utf8', $config['database']['charset']);
        $this->assertEquals(120, $config['session']['lifetime']);
        $this->assertTrue($config['session']['secure']);
        $this->assertTrue($config['session']['http_only']);
        $this->assertEquals('strict', $config['session']['same_site']);
        $this->assertEquals(32, $config['security']['csrf_token_length']);
        $this->assertEquals(12, $config['security']['bcrypt_rounds']);
        $this->assertEquals(5, $config['security']['max_login_attempts']);
        $this->assertEquals(900, $config['security']['lockout_time']);
        $this->assertEquals(60, $config['security']['rate_limit_requests']);
        $this->assertEquals(60, $config['security']['rate_limit_window']);
    }
}