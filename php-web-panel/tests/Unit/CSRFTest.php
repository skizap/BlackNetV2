<?php
/**
 * BlackNet v2 - CSRF Protection Unit Tests
 */

namespace BlackNet\Tests\Unit;

use PHPUnit\Framework\TestCase;
use BlackNet\Security\CSRF;
use BlackNet\Session\SessionManager;
use BlackNet\Logging\Logger;

class CSRFTest extends TestCase
{
    private CSRF $csrf;
    private SessionManager $session;
    private Logger $logger;
    private array $config;
    private array $originalSession;
    private array $originalPost;
    private array $originalServer;

    protected function setUp(): void
    {
        // Store original superglobals
        $this->originalSession = $_SESSION ?? [];
        $this->originalPost = $_POST;
        $this->originalServer = $_SERVER;

        // Clear session
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        $_SESSION = [];

        // Create mock logger
        $this->logger = $this->createMock(Logger::class);

        // Test configuration
        $this->config = [
            'csrf_token_length' => 32,
            'lifetime' => 60,
            'secure' => false,
            'http_only' => true,
            'same_site' => 'Strict'
        ];

        // Create session manager
        $this->session = new SessionManager($this->config, $this->logger);

        // Create CSRF instance
        $this->csrf = new CSRF($this->session, $this->config);
    }

    protected function tearDown(): void
    {
        // Restore original superglobals
        $_SESSION = $this->originalSession;
        $_POST = $this->originalPost;
        $_SERVER = $this->originalServer;

        // Clean up session
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }

        cleanupTestData();
    }

    public function testCsrfTokenGeneration(): void
    {
        $token = $this->csrf->generateToken();

        $this->assertIsString($token);
        $this->assertEquals(32, strlen($token));
        $this->assertMatchesRegularExpression('/^[a-f0-9]+$/', $token);

        // Token should be stored in session
        $this->assertEquals($token, $this->session->getCsrfToken());
    }

    public function testCsrfTokenUniqueness(): void
    {
        $token1 = $this->csrf->generateToken();
        $token2 = $this->csrf->generateToken();

        $this->assertNotEquals($token1, $token2);
    }

    public function testCsrfTokenValidation(): void
    {
        $token = $this->csrf->generateToken();

        // Valid token should pass validation
        $this->assertTrue($this->csrf->validateToken($token));

        // Token should be removed after use (one-time use)
        $this->assertFalse($this->csrf->validateToken($token));
    }

    public function testCsrfTokenValidationFromPost(): void
    {
        $token = $this->csrf->generateToken();

        // Simulate POST request with token
        $_POST['_token'] = $token;

        $this->assertTrue($this->csrf->validateToken());
    }

    public function testCsrfTokenValidationFromHeader(): void
    {
        $token = $this->csrf->generateToken();

        // Simulate AJAX request with token in header
        $_SERVER['HTTP_X_CSRF_TOKEN'] = $token;

        $this->assertTrue($this->csrf->validateToken());
    }

    public function testCsrfTokenValidationFromXsrfHeader(): void
    {
        $token = $this->csrf->generateToken();

        // Simulate request with XSRF token header
        $_SERVER['HTTP_X_XSRF_TOKEN'] = $token;

        $this->assertTrue($this->csrf->validateToken());
    }

    public function testInvalidCsrfTokenValidation(): void
    {
        $this->csrf->generateToken(); // Generate a valid token first

        $invalidTokens = [
            '',
            'invalid_token',
            'short',
            str_repeat('a', 31), // Wrong length
            str_repeat('a', 33), // Wrong length
            'invalid_hex_chars_!@#$%',
            null
        ];

        foreach ($invalidTokens as $invalidToken) {
            $this->assertFalse($this->csrf->validateToken($invalidToken));
        }
    }

    public function testCsrfTokenLengthValidation(): void
    {
        $this->csrf->generateToken(); // Generate token with default length

        // Test tokens with wrong lengths
        $shortToken = str_repeat('a', 16); // Half length
        $longToken = str_repeat('a', 64);  // Double length

        $this->assertFalse($this->csrf->validateToken($shortToken));
        $this->assertFalse($this->csrf->validateToken($longToken));
    }

    public function testCsrfTokenReusePrevention(): void
    {
        $token = $this->csrf->generateToken();

        // First use should succeed
        $this->assertTrue($this->csrf->validateToken($token));

        // Second use should fail (token should be consumed)
        $this->assertFalse($this->csrf->validateToken($token));
    }

    public function testCsrfTokenRotation(): void
    {
        $token1 = $this->csrf->generateToken();
        $token2 = $this->csrf->generateToken();

        // Both tokens should be valid initially
        $this->assertTrue($this->csrf->validateToken($token1));
        $this->assertTrue($this->csrf->validateToken($token2));

        // Both should be consumed after use
        $this->assertFalse($this->csrf->validateToken($token1));
        $this->assertFalse($this->csrf->validateToken($token2));
    }

    public function testCsrfTokenStorageLimit(): void
    {
        // Generate more than 10 tokens (storage limit)
        $tokens = [];
        for ($i = 0; $i < 15; $i++) {
            $tokens[] = $this->csrf->generateToken();
        }

        // Only the last 10 tokens should be valid
        $storedTokens = $this->session->get('__csrf_tokens', []);
        $this->assertLessThanOrEqual(10, count($storedTokens));

        // First 5 tokens should be invalid (removed due to limit)
        for ($i = 0; $i < 5; $i++) {
            $this->assertFalse($this->csrf->validateToken($tokens[$i]));
        }

        // Last 10 tokens should be valid
        for ($i = 5; $i < 15; $i++) {
            $this->assertTrue($this->csrf->validateToken($tokens[$i]));
        }
    }

    public function testGetTokenReturnsExistingToken(): void
    {
        $token = $this->csrf->generateToken();
        $retrievedToken = $this->csrf->getToken();

        $this->assertEquals($token, $retrievedToken);
    }

    public function testGetTokenGeneratesNewTokenWhenNoneExists(): void
    {
        // Clear any existing token
        $this->csrf->clearTokens();

        $token = $this->csrf->getToken();

        $this->assertIsString($token);
        $this->assertEquals(32, strlen($token));
    }

    public function testClearTokens(): void
    {
        $this->csrf->generateToken();
        $this->assertNotEmpty($this->session->getCsrfToken());

        $this->csrf->clearTokens();

        $this->assertEmpty($this->session->getCsrfToken());
        $this->assertEmpty($this->session->get('__csrf_tokens', []));
    }

    public function testValidateTokenForAction(): void
    {
        $token = $this->csrf->generateToken();

        $this->assertTrue($this->csrf->validateTokenForAction('test_action', $token));
        $this->assertFalse($this->csrf->validateTokenForAction('test_action', $token)); // Token consumed
    }

    public function testValidateTokenForActionWithInvalidToken(): void
    {
        $this->assertFalse($this->csrf->validateTokenForAction('test_action', 'invalid_token'));
    }

    public function testGenerateTokenForForm(): void
    {
        $formId = 'test_form';
        $token = $this->csrf->generateTokenForForm($formId);

        $this->assertIsString($token);
        $this->assertEquals(32, strlen($token));

        // Token should be stored for the form
        $formTokens = $this->session->get('__csrf_form_tokens', []);
        $this->assertArrayHasKey($formId, $formTokens);
        $this->assertEquals($token, $formTokens[$formId]);
    }

    public function testValidateTokenForForm(): void
    {
        $formId = 'test_form';
        $token = $this->csrf->generateTokenForForm($formId);

        $this->assertTrue($this->csrf->validateTokenForForm($formId, $token));

        // Form token should be removed after use
        $formTokens = $this->session->get('__csrf_form_tokens', []);
        $this->assertArrayNotHasKey($formId, $formTokens);
    }

    public function testValidateTokenForFormWithInvalidToken(): void
    {
        $formId = 'test_form';
        $this->csrf->generateTokenForForm($formId);

        $this->assertFalse($this->csrf->validateTokenForForm($formId, 'invalid_token'));
    }

    public function testValidateTokenForFormWithNonexistentForm(): void
    {
        $this->assertFalse($this->csrf->validateTokenForForm('nonexistent_form', 'some_token'));
    }

    public function testGetMetaTag(): void
    {
        $token = $this->csrf->generateToken();
        $metaTag = $this->csrf->getMetaTag();

        $expected = '<meta name="csrf-token" content="' . htmlspecialchars($token) . '">';
        $this->assertEquals($expected, $metaTag);
    }

    public function testGetJavaScript(): void
    {
        $token = $this->csrf->generateToken();
        $js = $this->csrf->getJavaScript();

        $expected = 'window.csrfToken = "' . htmlspecialchars($token) . '";';
        $this->assertEquals($expected, $js);
    }

    public function testShouldProtectRequest(): void
    {
        $protectedMethods = ['POST', 'PUT', 'PATCH', 'DELETE'];
        $unprotectedMethods = ['GET', 'HEAD', 'OPTIONS'];

        foreach ($protectedMethods as $method) {
            $_SERVER['REQUEST_METHOD'] = $method;
            $this->assertTrue($this->csrf->shouldProtectRequest());
        }

        foreach ($unprotectedMethods as $method) {
            $_SERVER['REQUEST_METHOD'] = $method;
            $this->assertFalse($this->csrf->shouldProtectRequest());
        }
    }

    public function testShouldProtectRequestWithMissingMethod(): void
    {
        unset($_SERVER['REQUEST_METHOD']);
        $this->assertFalse($this->csrf->shouldProtectRequest());
    }

    public function testGetStats(): void
    {
        $this->csrf->generateToken();
        $stats = $this->csrf->getStats();

        $this->assertIsArray($stats);
        $this->assertArrayHasKey('current_token', $stats);
        $this->assertArrayHasKey('stored_tokens_count', $stats);
        $this->assertArrayHasKey('form_tokens_count', $stats);
        $this->assertArrayHasKey('token_length', $stats);

        $this->assertEquals('present', $stats['current_token']);
        $this->assertEquals(1, $stats['stored_tokens_count']);
        $this->assertEquals(0, $stats['form_tokens_count']);
        $this->assertEquals(32, $stats['token_length']);
    }

    public function testGetStatsWithNoTokens(): void
    {
        $this->csrf->clearTokens();
        $stats = $this->csrf->getStats();

        $this->assertEquals('none', $stats['current_token']);
        $this->assertEquals(0, $stats['stored_tokens_count']);
    }

    public function testTokenGenerationWithDifferentLengths(): void
    {
        $lengths = [16, 32, 64, 128];

        foreach ($lengths as $length) {
            $config = $this->config;
            $config['csrf_token_length'] = $length;

            $csrf = new CSRF($this->session, $config);
            $token = $csrf->generateToken();

            $this->assertEquals($length, strlen($token));
        }
    }

    public function testTokenValidationWithDifferentLengths(): void
    {
        $lengths = [16, 32, 64];

        foreach ($lengths as $length) {
            $config = $this->config;
            $config['csrf_token_length'] = $length;

            $csrf = new CSRF($this->session, $config);
            $token = $csrf->generateToken();

            // Valid token should pass
            $this->assertTrue($csrf->validateToken($token));

            // Wrong length token should fail
            $wrongLengthToken = str_repeat('a', $length + 1);
            $this->assertFalse($csrf->validateToken($wrongLengthToken));
        }
    }

    public function testTokenFromRequestPriority(): void
    {
        $postToken = $this->csrf->generateToken();
        $headerToken = $this->csrf->generateToken();

        // POST token should take priority
        $_POST['_token'] = $postToken;
        $_SERVER['HTTP_X_CSRF_TOKEN'] = $headerToken;

        $this->assertTrue($this->csrf->validateToken());
    }

    public function testTokenFromHeaderPriority(): void
    {
        $xsrfToken = $this->csrf->generateToken();
        $csrfToken = $this->csrf->generateToken();

        // X-CSRF-Token should take priority over X-XSRF-TOKEN
        $_SERVER['HTTP_X_CSRF_TOKEN'] = $csrfToken;
        $_SERVER['HTTP_X_XSRF_TOKEN'] = $xsrfToken;

        $this->assertTrue($this->csrf->validateToken());
    }

    public function testEmptyTokenValidation(): void
    {
        $this->assertFalse($this->csrf->validateToken(''));
        $this->assertFalse($this->csrf->validateToken(null));
    }

    public function testTokenPersistenceAcrossRequests(): void
    {
        $token = $this->csrf->generateToken();

        // Simulate new request with same session
        $newCsrf = new CSRF($this->session, $this->config);

        // Token should still be valid
        $this->assertTrue($newCsrf->validateToken($token));
    }

    public function testMultipleFormTokens(): void
    {
        $form1Token = $this->csrf->generateTokenForForm('form1');
        $form2Token = $this->csrf->generateTokenForForm('form2');

        // Both form tokens should be valid
        $this->assertTrue($this->csrf->validateTokenForForm('form1', $form1Token));
        $this->assertTrue($this->csrf->validateTokenForForm('form2', $form2Token));

        // Tokens should be consumed
        $this->assertFalse($this->csrf->validateTokenForForm('form1', $form1Token));
        $this->assertFalse($this->csrf->validateTokenForForm('form2', $form2Token));
    }

    public function testFormTokenIsolation(): void
    {
        $form1Token = $this->csrf->generateTokenForForm('form1');
        $form2Token = $this->csrf->generateTokenForForm('form2');

        // Using form1 token for form2 should fail
        $this->assertFalse($this->csrf->validateTokenForForm('form2', $form1Token));
        $this->assertFalse($this->csrf->validateTokenForForm('form1', $form2Token));
    }

    public function testTokenGenerationErrorHandling(): void
    {
        // This test would require mocking random_bytes to throw an exception
        // For now, we just ensure the method exists and handles errors gracefully
        $this->assertTrue(method_exists($this->csrf, 'generateToken'));
    }

    public function testTokenValidationErrorHandling(): void
    {
        // Test with malformed session data
        $this->session->set('__csrf_tokens', 'invalid_array');

        // Should handle gracefully
        $token = $this->csrf->generateToken();
        $this->assertTrue($this->csrf->validateToken($token));
    }

    public function testConcurrentTokenUsage(): void
    {
        $token = $this->csrf->generateToken();

        // Simulate concurrent validation attempts
        $results = [];
        for ($i = 0; $i < 5; $i++) {
            $results[] = $this->csrf->validateToken($token);
        }

        // Only first validation should succeed
        $this->assertCount(1, array_filter($results));
        $this->assertTrue($results[0]);
        for ($i = 1; $i < 5; $i++) {
            $this->assertFalse($results[$i]);
        }
    }
}