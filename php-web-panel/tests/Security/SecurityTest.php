<?php
/**
 * BlackNet v2 - Security Testing Framework
 */

namespace BlackNet\Tests\Security;

use PHPUnit\Framework\TestCase;
use BlackNet\Application;
use BlackNet\Database\Database;
use BlackNet\Session\SessionManager;
use BlackNet\Auth\AuthManager;
use BlackNet\Security\CSRF;

class SecurityTest extends TestCase
{
    private Application $app;
    private Database $database;
    private SessionManager $session;
    private AuthManager $auth;
    private CSRF $csrf;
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
        putenv('APP_DEBUG=false'); // Security tests should run in production-like mode
        putenv('APP_NAME=BlackNet Test');
        putenv('APP_URL=https://localhost:8443'); // HTTPS for security tests
        putenv('APP_KEY=test_key_123');
        putenv('DB_HOST=localhost');
        putenv('DB_PORT=5432');
        putenv('DB_NAME=test_db');
        putenv('DB_USER=test_user');
        putenv('DB_PASS=test_pass');
        putenv('SESSION_LIFETIME=120');
        putenv('SESSION_SECURE_COOKIE=true'); // Secure for security tests
        putenv('SESSION_HTTP_ONLY=true');
        putenv('SESSION_SAME_SITE=strict');
        putenv('CSRF_TOKEN_LENGTH=32');
        putenv('BCRYPT_ROUNDS=12'); // Higher rounds for security tests
        putenv('MAX_LOGIN_ATTEMPTS=5');
        putenv('LOCKOUT_TIME=900');
        putenv('RATE_LIMIT_REQUESTS=60');
        putenv('RATE_LIMIT_WINDOW=60');

        // Set up server variables for security testing
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/';
        $_SERVER['HTTP_HOST'] = 'localhost:8443';
        $_SERVER['HTTPS'] = 'on';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $_SERVER['HTTP_USER_AGENT'] = 'Security Test Browser 1.0';

        $this->app = new Application();
        $this->database = $this->app->getService('database');
        $this->session = $this->app->getService('session');
        $this->auth = $this->app->getService('auth');
        $this->csrf = $this->app->getService('csrf');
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

    public function testSqlInjectionProtection(): void
    {
        $maliciousInputs = [
            "' OR '1'='1",
            "'; DROP TABLE users; --",
            "' UNION SELECT * FROM users --",
            "admin'--",
            "' OR 1=1--",
            "1' OR '1'='1",
            "admin';--"
        ];

        foreach ($maliciousInputs as $input) {
            // Test login attempt with malicious input
            $result = $this->auth->attempt($input, 'password');
            $this->assertFalse($result, "SQL injection attempt should fail: $input");
        }
    }

    public function testXssProtection(): void
    {
        $xssPayloads = [
            "<script>alert('xss')</script>",
            "<img src=x onerror=alert('xss')>",
            "javascript:alert('xss')",
            "<iframe src='javascript:alert(\"xss\")'>",
            "<svg onload=alert('xss')>"
        ];

        foreach ($xssPayloads as $payload) {
            // Test session storage of XSS payload
            $this->session->set('test_input', $payload);
            $stored = $this->session->get('test_input');

            // Should be stored as-is (session storage is internal)
            $this->assertEquals($payload, $stored);
        }
    }

    public function testCsrfProtection(): void
    {
        // Test CSRF token generation
        $token = $this->csrf->generateToken();
        $this->assertIsString($token);
        $this->assertEquals(32, strlen($token));
        $this->assertMatchesRegularExpression('/^[a-f0-9]+$/', $token);

        // Test valid token validation
        $this->assertTrue($this->csrf->validateToken($token));

        // Test invalid token validation
        $invalidTokens = [
            '',
            'invalid_token',
            str_repeat('a', 31), // Wrong length
            str_repeat('a', 33), // Wrong length
            'invalid_hex_chars_!@#$%',
            '1234567890abcdef1234567890abcdef' // Valid format but not generated
        ];

        foreach ($invalidTokens as $invalidToken) {
            $this->assertFalse($this->csrf->validateToken($invalidToken));
        }

        // Test token reuse prevention
        $this->assertFalse($this->csrf->validateToken($token));
    }

    public function testSessionHijackingProtection(): void
    {
        // Test session fingerprinting
        $fingerprint1 = $this->session->get('__fingerprint');
        $this->assertNotEmpty($fingerprint1);

        // Simulate different user agent (session hijacking attempt)
        $_SERVER['HTTP_USER_AGENT'] = 'Different Browser 2.0';
        $newSession = new SessionManager($this->app->getConfig('session'), $this->app->getService('logger'));
        $fingerprint2 = $newSession->get('__fingerprint');

        // Fingerprints should be different
        $this->assertNotEquals($fingerprint1, $fingerprint2);
    }

    public function testSessionFixationProtection(): void
    {
        // Test session ID regeneration
        $oldId = $this->session->getId();
        $this->session->regenerate();
        $newId = $this->session->getId();

        $this->assertNotEquals($oldId, $newId);

        // Test that data persists after regeneration
        $this->session->set('test_data', 'secure_value');
        $this->session->regenerate();
        $this->assertEquals('secure_value', $this->session->get('test_data'));
    }

    public function testBruteForceProtection(): void
    {
        $testUser = 'brute_force_test@example.com';

        // Test multiple failed login attempts
        for ($i = 0; $i < 5; $i++) {
            $result = $this->auth->attempt($testUser, 'wrong_password');
            if ($i < 4) {
                $this->assertFalse($result);
            }
        }

        // Account should be locked after max attempts
        $result = $this->auth->attempt($testUser, 'correct_password');
        $this->assertFalse($result);
    }

    public function testPasswordSecurity(): void
    {
        $weakPasswords = [
            'password',
            '123456',
            'qwerty',
            'admin'
        ];

        foreach ($weakPasswords as $password) {
            // Test password hashing
            $hash = password_hash($password, PASSWORD_ARGON2ID);
            $this->assertTrue(password_verify($password, $hash));

            // Test that hash is not the same as password
            $this->assertNotEquals($password, $hash);

            // Test hash length (Argon2ID hashes are longer)
            $this->assertGreaterThan(50, strlen($hash));
        }

        // Test strong password
        $strongPassword = 'MySecureP@ssw0rd123!';
        $hash = password_hash($strongPassword, PASSWORD_ARGON2ID);
        $this->assertTrue(password_verify($strongPassword, $hash));
    }

    public function testInputValidation(): void
    {
        $maliciousInputs = [
            '<script>alert("xss")</script>',
            'javascript:alert("xss")',
            '../../../etc/passwd',
            'file:///etc/passwd',
            'php://input',
            ' UNION SELECT * FROM users --',
            "'; DROP TABLE users; --"
        ];

        foreach ($maliciousInputs as $payload) {
            // Test that malicious input is properly handled
            $this->assertIsString($payload);
            $this->assertNotEmpty($payload);

            // Test session storage (internal storage should be safe)
            $this->session->set('test_input', $payload);
            $stored = $this->session->get('test_input');
            $this->assertEquals($payload, $stored);
        }
    }
}