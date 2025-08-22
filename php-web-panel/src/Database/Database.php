<?php
/**
 * BlackNet v2 - Database Connection Manager
 *
 * Secure database connection with prepared statements and connection pooling
 */

namespace BlackNet\Database;

use PDO;
use PDOException;
use BlackNet\Logging\Logger;
use Exception;

class Database
{
    /** @var PDO */
    private PDO $pdo;

    /** @var Logger */
    private Logger $logger;

    /** @var array */
    private array $config;

    /** @var bool */
    private bool $connected = false;

    /**
     * Database constructor
     */
    public function __construct(array $config, Logger $logger)
    {
        $this->config = $config;
        $this->logger = $logger;
        $this->connect();
    }

    /**
     * Establish database connection
     */
    private function connect(): void
    {
        try {
            $dsn = $this->buildDSN();
            $options = $this->getConnectionOptions();

            $this->pdo = new PDO($dsn, $this->config['user'], $this->config['pass'], $options);

            // Set error mode to exceptions
            $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

            // Set default fetch mode
            $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

            $this->connected = true;

            $this->logger->info('Database connection established successfully');

        } catch (PDOException $e) {
            $this->logger->error('Database connection failed', [
                'error' => $e->getMessage(),
                'host' => $this->config['host'],
                'database' => $this->config['name']
            ]);
            throw new Exception('Database connection failed: ' . $e->getMessage());
        }
    }

    /**
     * Build DSN string
     */
    private function buildDSN(): string
    {
        return sprintf(
            "pgsql:host=%s;port=%d;dbname=%s;user=%s;password=%s",
            $this->config['host'],
            $this->config['port'],
            $this->config['name'],
            $this->config['user'],
            $this->config['pass']
        );
    }

    /**
     * Get connection options
     */
    private function getConnectionOptions(): array
    {
        return [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_PERSISTENT => true,
            PDO::ATTR_TIMEOUT => 30,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
            PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => true,
            PDO::MYSQL_ATTR_SSL_KEY => null,
            PDO::MYSQL_ATTR_SSL_CERT => null,
            PDO::MYSQL_ATTR_SSL_CA => null
        ];
    }

    /**
     * Prepare statement
     */
    public function prepare(string $sql): \PDOStatement
    {
        $this->ensureConnection();
        return $this->pdo->prepare($sql);
    }

    /**
     * Execute query with parameters
     */
    public function query(string $sql, array $params = []): \PDOStatement
    {
        $this->ensureConnection();

        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);

            $this->logQuery($sql, $params);

            return $stmt;
        } catch (PDOException $e) {
            $this->logQueryError($sql, $params, $e);
            throw $e;
        }
    }

    /**
     * Execute SELECT query and return all results
     */
    public function select(string $sql, array $params = []): array
    {
        $stmt = $this->query($sql, $params);
        return $stmt->fetchAll();
    }

    /**
     * Execute SELECT query and return single result
     */
    public function selectOne(string $sql, array $params = []): ?array
    {
        $stmt = $this->query($sql, $params);
        $result = $stmt->fetch();
        return $result ?: null;
    }

    /**
     * Execute INSERT query and return last insert ID
     */
    public function insert(string $sql, array $params = []): string
    {
        $this->query($sql, $params);
        return $this->pdo->lastInsertId();
    }

    /**
     * Execute UPDATE or DELETE query and return affected rows
     */
    public function update(string $sql, array $params = []): int
    {
        $stmt = $this->query($sql, $params);
        return $stmt->rowCount();
    }

    /**
     * Execute DELETE query and return affected rows
     */
    public function delete(string $sql, array $params = []): int
    {
        return $this->update($sql, $params);
    }

    /**
     * Start transaction
     */
    public function beginTransaction(): bool
    {
        $this->ensureConnection();
        return $this->pdo->beginTransaction();
    }

    /**
     * Commit transaction
     */
    public function commit(): bool
    {
        return $this->pdo->commit();
    }

    /**
     * Rollback transaction
     */
    public function rollback(): bool
    {
        return $this->pdo->rollback();
    }

    /**
     * Check if in transaction
     */
    public function inTransaction(): bool
    {
        return $this->pdo->inTransaction();
    }

    /**
     * Get table columns
     */
    public function getColumns(string $table): array
    {
        $sql = "SELECT column_name, data_type, is_nullable, column_default
                FROM information_schema.columns
                WHERE table_name = ? AND table_schema = 'public'
                ORDER BY ordinal_position";

        return $this->select($sql, [$table]);
    }

    /**
     * Check if table exists
     */
    public function tableExists(string $table): bool
    {
        $sql = "SELECT EXISTS (
            SELECT 1 FROM information_schema.tables
            WHERE table_name = ? AND table_schema = 'public'
        )";

        $result = $this->selectOne($sql, [$table]);
        return $result['exists'] ?? false;
    }

    /**
     * Get database version
     */
    public function getVersion(): string
    {
        $stmt = $this->query("SELECT version()");
        return $stmt->fetchColumn();
    }

    /**
     * Get connection status
     */
    public function isConnected(): bool
    {
        return $this->connected;
    }

    /**
     * Reconnect to database
     */
    public function reconnect(): void
    {
        $this->connected = false;
        $this->connect();
    }

    /**
     * Ensure database connection is active
     */
    private function ensureConnection(): void
    {
        if (!$this->connected) {
            $this->connect();
        }

        // Test connection with a simple query
        try {
            $this->pdo->query('SELECT 1');
        } catch (PDOException $e) {
            $this->logger->warning('Database connection lost, reconnecting...');
            $this->reconnect();
        }
    }

    /**
     * Log query execution
     */
    private function logQuery(string $sql, array $params): void
    {
        // Only log in debug mode or for specific queries
        if (getenv('APP_DEBUG') === 'true' || $this->shouldLogQuery($sql)) {
            $this->logger->debug('Database query executed', [
                'sql' => $sql,
                'params' => $this->sanitizeParams($params),
                'execution_time' => microtime(true)
            ]);
        }
    }

    /**
     * Log query error
     */
    private function logQueryError(string $sql, array $params, PDOException $e): void
    {
        $this->logger->error('Database query failed', [
            'sql' => $sql,
            'params' => $this->sanitizeParams($params),
            'error' => $e->getMessage(),
            'code' => $e->getCode()
        ]);
    }

    /**
     * Check if query should be logged
     */
    private function shouldLogQuery(string $sql): bool
    {
        $logQueries = ['INSERT', 'UPDATE', 'DELETE', 'ALTER', 'DROP', 'CREATE'];
        $firstWord = strtoupper(explode(' ', trim($sql))[0]);
        return in_array($firstWord, $logQueries);
    }

    /**
     * Sanitize parameters for logging
     */
    private function sanitizeParams(array $params): array
    {
        $sanitized = [];
        foreach ($params as $key => $value) {
            if (is_string($value) && strlen($value) > 100) {
                $sanitized[$key] = substr($value, 0, 100) . '...';
            } elseif (is_string($value) && $this->isSensitiveField($key)) {
                $sanitized[$key] = '[REDACTED]';
            } else {
                $sanitized[$key] = $value;
            }
        }
        return $sanitized;
    }

    /**
     * Check if field contains sensitive data
     */
    private function isSensitiveField(string $key): bool
    {
        $sensitiveFields = [
            'password', 'password_hash', 'token', 'secret', 'key',
            'ssn', 'credit_card', 'api_key', 'auth_token'
        ];

        return in_array(strtolower($key), $sensitiveFields);
    }

    /**
     * Get PDO instance (for advanced usage)
     */
    public function getPdo(): PDO
    {
        return $this->pdo;
    }

    /**
     * Escape identifier
     */
    public function quoteIdentifier(string $identifier): string
    {
        return $this->pdo->quote($identifier);
    }

    /**
     * Escape value
     */
    public function quote(string $value): string
    {
        return $this->pdo->quote($value);
    }
}