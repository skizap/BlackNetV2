<?php
/**
 * BlackNet v2 - Database Unit Tests
 */

namespace BlackNet\Tests\Unit;

use PHPUnit\Framework\TestCase;
use BlackNet\Database\Database;
use BlackNet\Logging\Logger;
use PDO;
use PDOStatement;
use PDOException;

class DatabaseTest extends TestCase
{
    private Database $database;
    private Logger $logger;
    private array $config;

    protected function setUp(): void
    {
        // Create mock logger
        $this->logger = $this->createMock(Logger::class);

        // Test configuration for SQLite in-memory database
        $this->config = [
            'host' => ':memory:',
            'port' => 0,
            'name' => 'test_db',
            'user' => '',
            'pass' => '',
            'charset' => 'utf8'
        ];

        // Create database instance
        $this->database = new Database($this->config, $this->logger);

        // Set up test tables
        $this->setupTestTables();
    }

    protected function tearDown(): void
    {
        cleanupTestData();
    }

    private function setupTestTables(): void
    {
        // Create test tables
        $this->database->query("
            CREATE TABLE test_users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                username TEXT UNIQUE NOT NULL,
                email TEXT UNIQUE NOT NULL,
                password_hash TEXT NOT NULL,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP
            )
        ");

        $this->database->query("
            CREATE TABLE test_posts (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER,
                title TEXT NOT NULL,
                content TEXT,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (user_id) REFERENCES test_users(id)
            )
        ");
    }

    public function testDatabaseConnection(): void
    {
        $this->assertTrue($this->database->isConnected());
        $this->assertInstanceOf(PDO::class, $this->database->getPdo());
    }

    public function testPrepareStatement(): void
    {
        $sql = "SELECT * FROM test_users WHERE id = ?";
        $stmt = $this->database->prepare($sql);

        $this->assertInstanceOf(PDOStatement::class, $stmt);
    }

    public function testQueryExecution(): void
    {
        // Insert test data
        $insertSql = "INSERT INTO test_users (username, email, password_hash) VALUES (?, ?, ?)";
        $stmt = $this->database->query($insertSql, ['testuser', 'test@example.com', 'hashed_password']);

        $this->assertInstanceOf(PDOStatement::class, $stmt);

        // Verify insertion
        $selectSql = "SELECT * FROM test_users WHERE username = ?";
        $result = $this->database->selectOne($selectSql, ['testuser']);

        $this->assertIsArray($result);
        $this->assertEquals('testuser', $result['username']);
        $this->assertEquals('test@example.com', $result['email']);
    }

    public function testSelectAll(): void
    {
        // Insert multiple records
        $this->database->query(
            "INSERT INTO test_users (username, email, password_hash) VALUES (?, ?, ?)",
            ['user1', 'user1@example.com', 'hash1']
        );
        $this->database->query(
            "INSERT INTO test_users (username, email, password_hash) VALUES (?, ?, ?)",
            ['user2', 'user2@example.com', 'hash2']
        );

        $results = $this->database->select("SELECT * FROM test_users ORDER BY username");

        $this->assertIsArray($results);
        $this->assertCount(2, $results);
        $this->assertEquals('user1', $results[0]['username']);
        $this->assertEquals('user2', $results[1]['username']);
    }

    public function testSelectOne(): void
    {
        $this->database->query(
            "INSERT INTO test_users (username, email, password_hash) VALUES (?, ?, ?)",
            ['testuser', 'test@example.com', 'hashed_password']
        );

        $result = $this->database->selectOne("SELECT * FROM test_users WHERE username = ?", ['testuser']);

        $this->assertIsArray($result);
        $this->assertEquals('testuser', $result['username']);
        $this->assertEquals('test@example.com', $result['email']);
    }

    public function testSelectOneNotFound(): void
    {
        $result = $this->database->selectOne("SELECT * FROM test_users WHERE username = ?", ['nonexistent']);

        $this->assertNull($result);
    }

    public function testInsert(): void
    {
        $insertId = $this->database->insert(
            "INSERT INTO test_users (username, email, password_hash) VALUES (?, ?, ?)",
            ['newuser', 'new@example.com', 'new_hash']
        );

        $this->assertIsString($insertId);
        $this->assertGreaterThan(0, (int)$insertId);

        // Verify insertion
        $result = $this->database->selectOne("SELECT * FROM test_users WHERE id = ?", [$insertId]);
        $this->assertEquals('newuser', $result['username']);
    }

    public function testUpdate(): void
    {
        // Insert test data
        $this->database->insert(
            "INSERT INTO test_users (username, email, password_hash) VALUES (?, ?, ?)",
            ['updateuser', 'update@example.com', 'old_hash']
        );

        // Update data
        $affectedRows = $this->database->update(
            "UPDATE test_users SET password_hash = ? WHERE username = ?",
            ['new_hash', 'updateuser']
        );

        $this->assertEquals(1, $affectedRows);

        // Verify update
        $result = $this->database->selectOne("SELECT * FROM test_users WHERE username = ?", ['updateuser']);
        $this->assertEquals('new_hash', $result['password_hash']);
    }

    public function testDelete(): void
    {
        // Insert test data
        $this->database->insert(
            "INSERT INTO test_users (username, email, password_hash) VALUES (?, ?, ?)",
            ['deleteuser', 'delete@example.com', 'delete_hash']
        );

        // Delete data
        $affectedRows = $this->database->delete(
            "DELETE FROM test_users WHERE username = ?",
            ['deleteuser']
        );

        $this->assertEquals(1, $affectedRows);

        // Verify deletion
        $result = $this->database->selectOne("SELECT * FROM test_users WHERE username = ?", ['deleteuser']);
        $this->assertNull($result);
    }

    public function testTransactionCommit(): void
    {
        $this->database->beginTransaction();

        // Insert data within transaction
        $this->database->insert(
            "INSERT INTO test_users (username, email, password_hash) VALUES (?, ?, ?)",
            ['txuser', 'tx@example.com', 'tx_hash']
        );

        $this->database->commit();

        // Verify data was committed
        $result = $this->database->selectOne("SELECT * FROM test_users WHERE username = ?", ['txuser']);
        $this->assertEquals('txuser', $result['username']);
    }

    public function testTransactionRollback(): void
    {
        $this->database->beginTransaction();

        // Insert data within transaction
        $this->database->insert(
            "INSERT INTO test_users (username, email, password_hash) VALUES (?, ?, ?)",
            ['rollbackuser', 'rollback@example.com', 'rollback_hash']
        );

        $this->database->rollback();

        // Verify data was rolled back
        $result = $this->database->selectOne("SELECT * FROM test_users WHERE username = ?", ['rollbackuser']);
        $this->assertNull($result);
    }

    public function testInTransaction(): void
    {
        $this->assertFalse($this->database->inTransaction());

        $this->database->beginTransaction();
        $this->assertTrue($this->database->inTransaction());

        $this->database->commit();
        $this->assertFalse($this->database->inTransaction());
    }

    public function testTableExists(): void
    {
        $this->assertTrue($this->database->tableExists('test_users'));
        $this->assertTrue($this->database->tableExists('test_posts'));
        $this->assertFalse($this->database->tableExists('nonexistent_table'));
    }

    public function testGetVersion(): void
    {
        $version = $this->database->getVersion();
        $this->assertIsString($version);
        $this->assertNotEmpty($version);
    }

    public function testGetColumns(): void
    {
        $columns = $this->database->getColumns('test_users');

        $this->assertIsArray($columns);
        $this->assertNotEmpty($columns);

        // Check for expected columns
        $columnNames = array_column($columns, 'column_name');
        $this->assertContains('id', $columnNames);
        $this->assertContains('username', $columnNames);
        $this->assertContains('email', $columnNames);
        $this->assertContains('password_hash', $columnNames);
        $this->assertContains('created_at', $columnNames);
    }

    public function testQueryErrorHandling(): void
    {
        $this->expectException(PDOException::class);

        // Try to insert duplicate username (should violate unique constraint)
        $this->database->insert(
            "INSERT INTO test_users (username, email, password_hash) VALUES (?, ?, ?)",
            ['testuser', 'test@example.com', 'hash1']
        );

        $this->database->insert(
            "INSERT INTO test_users (username, email, password_hash) VALUES (?, ?, ?)",
            ['testuser', 'test2@example.com', 'hash2']
        );
    }

    public function testForeignKeyConstraint(): void
    {
        // Insert user first
        $userId = $this->database->insert(
            "INSERT INTO test_users (username, email, password_hash) VALUES (?, ?, ?)",
            ['fkuser', 'fk@example.com', 'fk_hash']
        );

        // Insert post with valid foreign key
        $postId = $this->database->insert(
            "INSERT INTO test_posts (user_id, title, content) VALUES (?, ?, ?)",
            [$userId, 'Test Post', 'Test content']
        );

        $this->assertIsString($postId);

        // Verify the relationship
        $post = $this->database->selectOne("SELECT * FROM test_posts WHERE id = ?", [$postId]);
        $this->assertEquals($userId, $post['user_id']);
    }

    public function testForeignKeyViolation(): void
    {
        $this->expectException(PDOException::class);

        // Try to insert post with non-existent user ID
        $this->database->insert(
            "INSERT INTO test_posts (user_id, title, content) VALUES (?, ?, ?)",
            [999, 'Invalid Post', 'This should fail']
        );
    }

    public function testComplexQueryWithJoins(): void
    {
        // Insert test data
        $userId = $this->database->insert(
            "INSERT INTO test_users (username, email, password_hash) VALUES (?, ?, ?)",
            ['joinuser', 'join@example.com', 'join_hash']
        );

        $this->database->insert(
            "INSERT INTO test_posts (user_id, title, content) VALUES (?, ?, ?)",
            [$userId, 'Join Test Post', 'Testing joins']
        );

        // Test join query
        $results = $this->database->select("
            SELECT u.username, u.email, p.title, p.content
            FROM test_users u
            JOIN test_posts p ON u.id = p.user_id
            WHERE u.username = ?
        ", ['joinuser']);

        $this->assertCount(1, $results);
        $this->assertEquals('joinuser', $results[0]['username']);
        $this->assertEquals('Join Test Post', $results[0]['title']);
    }

    public function testParameterizedQuerySecurity(): void
    {
        // Test that parameters are properly escaped
        $username = "'; DROP TABLE test_users; --";
        $email = "test@example.com";
        $password = "password";

        // This should not execute the DROP TABLE due to proper parameterization
        $this->database->insert(
            "INSERT INTO test_users (username, email, password_hash) VALUES (?, ?, ?)",
            [$username, $email, $password]
        );

        // Verify the table still exists and data was inserted
        $result = $this->database->selectOne(
            "SELECT * FROM test_users WHERE username = ?",
            [$username]
        );

        $this->assertIsArray($result);
        $this->assertEquals($username, $result['username']);

        // Verify table still exists
        $this->assertTrue($this->database->tableExists('test_users'));
    }

    public function testEmptyResultSet(): void
    {
        $results = $this->database->select("SELECT * FROM test_users WHERE username = ?", ['nonexistent']);
        $this->assertIsArray($results);
        $this->assertEmpty($results);
    }

    public function testLargeDatasetHandling(): void
    {
        // Insert multiple records
        for ($i = 0; $i < 100; $i++) {
            $this->database->insert(
                "INSERT INTO test_users (username, email, password_hash) VALUES (?, ?, ?)",
                ["user{$i}", "user{$i}@example.com", "hash{$i}"]
            );
        }

        // Test pagination-like query
        $results = $this->database->select(
            "SELECT * FROM test_users ORDER BY username LIMIT ? OFFSET ?",
            [10, 20]
        );

        $this->assertCount(10, $results);
        $this->assertEquals('user20', $results[0]['username']);
    }

    public function testSpecialCharactersInData(): void
    {
        $specialUsername = "test'user\"with&special<characters>";
        $specialEmail = "test+special@example.com";
        $specialContent = "Content with émojis 🎉 and spëcial chärs";

        $this->database->insert(
            "INSERT INTO test_users (username, email, password_hash) VALUES (?, ?, ?)",
            [$specialUsername, $specialEmail, 'hash']
        );

        $result = $this->database->selectOne(
            "SELECT * FROM test_users WHERE username = ?",
            [$specialUsername]
        );

        $this->assertEquals($specialUsername, $result['username']);
        $this->assertEquals($specialEmail, $result['email']);
    }

    public function testNullValueHandling(): void
    {
        // Insert with NULL content
        $this->database->insert(
            "INSERT INTO test_posts (user_id, title, content) VALUES (?, ?, ?)",
            [1, 'Test Title', null]
        );

        $result = $this->database->selectOne(
            "SELECT * FROM test_posts WHERE title = ?",
            ['Test Title']
        );

        $this->assertNull($result['content']);
    }

    public function testReconnection(): void
    {
        // Test reconnection capability
        $this->assertTrue($this->database->isConnected());

        // Force reconnection
        $this->database->reconnect();

        $this->assertTrue($this->database->isConnected());

        // Verify functionality still works after reconnection
        $result = $this->database->selectOne("SELECT COUNT(*) as count FROM test_users");
        $this->assertIsArray($result);
        $this->assertArrayHasKey('count', $result);
    }
}