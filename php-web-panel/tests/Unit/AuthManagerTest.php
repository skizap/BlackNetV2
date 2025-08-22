<?php
/**
 * BlackNet v2 - AuthManager Unit Tests
 */

namespace BlackNet\Tests\Unit;

use PHPUnit\Framework\TestCase;
use BlackNet\Auth\AuthManager;
use BlackNet\Auth\User;
use BlackNet\Database\Database;
use BlackNet\Session\SessionManager;
use BlackNet\Logging\Logger;

class AuthManagerTest extends TestCase
{
    private AuthManager $auth;
    private Database $database;
    private SessionManager $session;
    private Logger $logger;

    protected function setUp(): void
    {
        // Create mock database
        $this->database = createTestDatabase();

        // Create mock session
        $this->session = $this->createMock(SessionManager::class);

        // Create mock logger
        $this->logger = $this->createMock(Logger::class);

        // Create AuthManager instance
        $this->auth = new AuthManager(
            $this->database,
            $this->session,
            $this->logger,
            [
                'bcrypt_rounds' => 4, // Lower for testing
                'max_login_attempts' => 5,
                'lockout_time' => 900
            ]
        );
    }

    protected function tearDown(): void
    {
        cleanupTestData();
    }

    public function testUserCreation(): void
    {
        $userData = createTestUser();

        $user = User::fromArray($userData);

        $this->assertEquals(1, $user->id);
        $this->assertEquals('testuser', $user->username);
        $this->assertEquals('test@example.com', $user->email);
        $this->assertTrue($user->isActive());
        $this->assertFalse($user->isAdmin());
    }

    public function testUserRoleChecking(): void
    {
        $adminUser = createTestUser(['role' => 'admin']);
        $analystUser = createTestUser(['role' => 'analyst']);
        $regularUser = createTestUser(['role' => 'user']);

        $admin = User::fromArray($adminUser);
        $analyst = User::fromArray($analystUser);
        $user = User::fromArray($regularUser);

        $this->assertTrue($admin->isAdmin());
        $this->assertTrue($admin->isAnalyst());
        $this->assertTrue($analyst->isAnalyst());
        $this->assertFalse($analyst->isAdmin());
        $this->assertFalse($user->isAdmin());
        $this->assertFalse($user->isAnalyst());
    }

    public function testUserPermissions(): void
    {
        $adminUser = createTestUser(['role' => 'admin']);
        $analystUser = createTestUser(['role' => 'analyst']);
        $regularUser = createTestUser(['role' => 'user']);

        $admin = User::fromArray($adminUser);
        $analyst = User::fromArray($analystUser);
        $user = User::fromArray($regularUser);

        // Admin permissions
        $this->assertTrue($admin->hasPermission('manage_users'));
        $this->assertTrue($admin->hasPermission('view_audit_logs'));
        $this->assertTrue($admin->hasPermission('execute_commands'));

        // Analyst permissions
        $this->assertFalse($analyst->hasPermission('manage_users'));
        $this->assertTrue($analyst->hasPermission('view_audit_logs'));
        $this->assertTrue($analyst->hasPermission('execute_commands'));

        // Regular user permissions
        $this->assertFalse($user->hasPermission('manage_users'));
        $this->assertFalse($user->hasPermission('view_audit_logs'));
        $this->assertFalse($user->hasPermission('execute_commands'));
        $this->assertTrue($user->hasPermission('view_education'));
    }

    public function testPasswordVerification(): void
    {
        $password = 'testpassword123';
        $hash = password_hash($password, PASSWORD_ARGON2ID);

        $userData = createTestUser(['password_hash' => $hash]);
        $user = User::fromArray($userData);

        // Test correct password
        $this->assertTrue(password_verify($password, $user->password_hash));

        // Test incorrect password
        $this->assertFalse(password_verify('wrongpassword', $user->password_hash));
    }

    public function testUserLockout(): void
    {
        $userData = createTestUser(['failed_login_attempts' => 5]);
        $user = User::fromArray($userData);

        $this->assertTrue($user->isLocked());
    }

    public function testUserVerification(): void
    {
        $unverifiedUser = createTestUser(['is_verified' => false]);
        $verifiedUser = createTestUser(['is_verified' => true]);

        $unverified = User::fromArray($unverifiedUser);
        $verified = User::fromArray($verifiedUser);

        $this->assertTrue($unverified->needsVerification());
        $this->assertFalse($verified->needsVerification());
    }

    public function testUserActivity(): void
    {
        $activeUser = createTestUser(['is_active' => true]);
        $inactiveUser = createTestUser(['is_active' => false]);

        $active = User::fromArray($activeUser);
        $inactive = User::fromArray($inactiveUser);

        $this->assertTrue($active->isActive());
        $this->assertFalse($inactive->isActive());
    }

    public function testMFAStatus(): void
    {
        $mfaUser = createTestUser([
            'mfa_enabled' => true,
            'mfa_secret' => 'JBSWY3DPEHPK3PXP'
        ]);
        $noMfaUser = createTestUser([
            'mfa_enabled' => false,
            'mfa_secret' => null
        ]);

        $withMFA = User::fromArray($mfaUser);
        $withoutMFA = User::fromArray($noMfaUser);

        $this->assertTrue($withMFA->hasMFA());
        $this->assertFalse($withoutMFA->hasMFA());
    }

    public function testPasswordAge(): void
    {
        $oldPassword = createTestUser([
            'password_changed_at' => date('Y-m-d H:i:s', strtotime('-100 days'))
        ]);
        $recentPassword = createTestUser([
            'password_changed_at' => date('Y-m-d H:i:s', strtotime('-10 days'))
        ]);

        $old = User::fromArray($oldPassword);
        $recent = User::fromArray($recentPassword);

        $this->assertTrue($old->passwordNeedsChange());
        $this->assertFalse($recent->passwordNeedsChange());
    }

    public function testUserDisplayName(): void
    {
        $userData = createTestUser(['username' => 'testuser']);
        $user = User::fromArray($userData);

        $this->assertEquals('testuser', $user->getDisplayName());
    }

    public function testUserAvatar(): void
    {
        $userData = createTestUser(['email' => 'test@example.com']);
        $user = User::fromArray($userData);

        $avatar = $user->getAvatarUrl();
        $this->assertStringContains('gravatar.com', $avatar);
        $this->assertStringContains(md5('test@example.com'), $avatar);
    }

    public function testLastLoginRelative(): void
    {
        $userWithLogin = createTestUser([
            'last_login_at' => date('Y-m-d H:i:s', strtotime('-1 hour'))
        ]);
        $userWithoutLogin = createTestUser([
            'last_login_at' => null
        ]);

        $withLogin = User::fromArray($userWithLogin);
        $withoutLogin = User::fromArray($userWithoutLogin);

        $this->assertStringContains('hour ago', $withLogin->getLastLoginRelative());
        $this->assertEquals('Never', $withoutLogin->getLastLoginRelative());
    }
}