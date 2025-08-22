<?php
/**
 * BlackNet v2 - Test Bootstrap
 *
 * Sets up the testing environment
 */

// Set testing environment
putenv('APP_ENV=testing');
putenv('APP_DEBUG=true');

// Load Composer autoloader
require_once __DIR__ . '/../vendor/autoload.php';

// Load environment variables
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->load();

// Set up error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Create logs directory for tests
$logsDir = __DIR__ . '/../logs';
if (!is_dir($logsDir)) {
    mkdir($logsDir, 0755, true);
}

// Mock session for testing
if (!isset($_SESSION)) {
    $_SESSION = [];
}

// Helper function to reset application state between tests
function resetApplication()
{
    if (isset($_SESSION)) {
        $_SESSION = [];
    }

    if (isset($_POST)) {
        $_POST = [];
    }

    if (isset($_GET)) {
        $_GET = [];
    }

    if (isset($_FILES)) {
        $_FILES = [];
    }

    if (isset($_COOKIE)) {
        $_COOKIE = [];
    }
}

// Helper function to create test user
function createTestUser(array $overrides = []): array
{
    return array_merge([
        'id' => 1,
        'username' => 'testuser',
        'email' => 'test@example.com',
        'password_hash' => password_hash('password123', PASSWORD_ARGON2ID),
        'salt' => 'testsalt',
        'role' => 'user',
        'is_active' => true,
        'is_verified' => true,
        'mfa_secret' => null,
        'mfa_enabled' => false,
        'last_login_at' => null,
        'failed_login_attempts' => 0,
        'locked_until' => null,
        'password_changed_at' => date('Y-m-d H:i:s'),
        'created_at' => date('Y-m-d H:i:s'),
        'updated_at' => date('Y-m-d H:i:s'),
        'deleted_at' => null
    ], $overrides);
}

// Helper function to create test database connection
function createTestDatabase(): BlackNet\Database\Database
{
    // Use SQLite in-memory database for testing
    $pdo = new PDO('sqlite::memory:');

    // Create test tables
    $pdo->exec("
        CREATE TABLE users (
            id INTEGER PRIMARY KEY,
            username TEXT UNIQUE NOT NULL,
            email TEXT UNIQUE NOT NULL,
            password_hash TEXT NOT NULL,
            salt TEXT NOT NULL,
            role TEXT DEFAULT 'user',
            is_active BOOLEAN DEFAULT 1,
            is_verified BOOLEAN DEFAULT 0,
            mfa_secret TEXT,
            mfa_enabled BOOLEAN DEFAULT 0,
            last_login_at TEXT,
            failed_login_attempts INTEGER DEFAULT 0,
            locked_until TEXT,
            password_changed_at TEXT DEFAULT CURRENT_TIMESTAMP,
            created_at TEXT DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
            deleted_at TEXT
        )
    ");

    $pdo->exec("
        CREATE TABLE audit_logs (
            id INTEGER PRIMARY KEY,
            user_id INTEGER,
            action TEXT NOT NULL,
            resource_type TEXT NOT NULL,
            resource_id INTEGER,
            old_values TEXT,
            new_values TEXT,
            ip_address TEXT,
            user_agent TEXT,
            timestamp TEXT DEFAULT CURRENT_TIMESTAMP
        )
    ");

    // Create a mock database instance
    return new class($pdo) extends BlackNet\Database\Database {
        private PDO $pdo;

        public function __construct(PDO $pdo)
        {
            $this->pdo = $pdo;
        }

        public function prepare(string $sql): PDOStatement
        {
            return $this->pdo->prepare($sql);
        }

        public function query(string $sql, array $params = []): PDOStatement
        {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt;
        }

        public function select(string $sql, array $params = []): array
        {
            $stmt = $this->query($sql, $params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        public function selectOne(string $sql, array $params = []): ?array
        {
            $stmt = $this->query($sql, $params);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return $result ?: null;
        }

        public function insert(string $sql, array $params = []): string
        {
            $this->query($sql, $params);
            return $this->pdo->lastInsertId();
        }

        public function update(string $sql, array $params = []): int
        {
            $stmt = $this->query($sql, $params);
            return $stmt->rowCount();
        }

        public function isConnected(): bool
        {
            return true;
        }

        public function getVersion(): string
        {
            return 'Test Database';
        }
    };
}

// Helper function to generate test CSRF token
function generateTestCsrfToken(): string
{
    return bin2hex(random_bytes(16));
}

// Helper function to mock authenticated user
function mockAuthenticatedUser(array $userData = []): void
{
    $user = createTestUser($userData);
    $_SESSION['user_id'] = $user['id'];
}

// Clean up function
function cleanupTestData(): void
{
    resetApplication();
}