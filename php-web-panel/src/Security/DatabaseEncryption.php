<?php
/**
 * BlackNet v2 - Database Encryption Manager
 *
 * Handles encryption/decryption of sensitive database fields
 */

namespace BlackNet\Security;

use Exception;
use PDO;

class DatabaseEncryption
{
    /** @var KeyManager */
    private KeyManager $keyManager;

    /** @var PDO */
    private PDO $pdo;

    /** @var array */
    private array $encryptedFields = [
        'users' => ['email', 'ip_address', 'user_agent'],
        'clients' => ['ip_address', 'hostname', 'operating_system'],
        'commands' => ['command_data'],
        'audit_logs' => ['ip_address', 'user_agent'],
        'sessions' => ['ip_address', 'user_agent'],
        'malware_templates' => ['template_data']
    ];

    /**
     * DatabaseEncryption constructor
     */
    public function __construct(PDO $pdo, KeyManager $keyManager)
    {
        $this->pdo = $pdo;
        $this->keyManager = $keyManager;
    }

    /**
     * Encrypt data before storing in database
     */
    public function encryptForStorage(string $table, string $field, string $data): string
    {
        if (!$this->isFieldEncrypted($table, $field)) {
            return $data;
        }

        try {
            $keyPurpose = $this->getKeyPurpose($table, $field);
            return $this->keyManager->encrypt($data, $keyPurpose);
        } catch (Exception $e) {
            throw new Exception("Failed to encrypt data for {$table}.{$field}: " . $e->getMessage());
        }
    }

    /**
     * Decrypt data after retrieving from database
     */
    public function decryptFromStorage(string $table, string $field, string $encryptedData): string
    {
        if (!$this->isFieldEncrypted($table, $field)) {
            return $encryptedData;
        }

        try {
            $keyPurpose = $this->getKeyPurpose($table, $field);
            return $this->keyManager->decrypt($encryptedData, $keyPurpose);
        } catch (Exception $e) {
            throw new Exception("Failed to decrypt data for {$table}.{$field}: " . $e->getMessage());
        }
    }

    /**
     * Encrypt entire row before insert/update
     */
    public function encryptRow(string $table, array $row): array
    {
        if (!isset($this->encryptedFields[$table])) {
            return $row;
        }

        $encryptedRow = $row;
        foreach ($this->encryptedFields[$table] as $field) {
            if (isset($row[$field]) && $row[$field] !== null) {
                $encryptedRow[$field] = $this->encryptForStorage($table, $field, $row[$field]);
            }
        }

        return $encryptedRow;
    }

    /**
     * Decrypt entire row after select
     */
    public function decryptRow(string $table, array $row): array
    {
        if (!isset($this->encryptedFields[$table])) {
            return $row;
        }

        $decryptedRow = $row;
        foreach ($this->encryptedFields[$table] as $field) {
            if (isset($row[$field]) && $row[$field] !== null) {
                $decryptedRow[$field] = $this->decryptFromStorage($table, $field, $row[$field]);
            }
        }

        return $decryptedRow;
    }

    /**
     * Encrypt multiple rows
     */
    public function encryptRows(string $table, array $rows): array
    {
        return array_map(fn($row) => $this->encryptRow($table, $row), $rows);
    }

    /**
     * Decrypt multiple rows
     */
    public function decryptRows(string $table, array $rows): array
    {
        return array_map(fn($row) => $this->decryptRow($table, $row), $rows);
    }

    /**
     * Check if a field should be encrypted
     */
    public function isFieldEncrypted(string $table, string $field): bool
    {
        return isset($this->encryptedFields[$table]) &&
               in_array($field, $this->encryptedFields[$table]);
    }

    /**
     * Get key purpose for table/field combination
     */
    private function getKeyPurpose(string $table, string $field): string
    {
        $purposeMap = [
            'email' => 'email',
            'ip_address' => 'ip',
            'user_agent' => 'user_agent',
            'command_data' => 'command',
            'template_data' => 'malware',
            'hostname' => 'encryption',
            'operating_system' => 'encryption'
        ];

        return $purposeMap[$field] ?? 'encryption';
    }

    /**
     * Get encrypted fields for a table
     */
    public function getEncryptedFields(string $table): array
    {
        return $this->encryptedFields[$table] ?? [];
    }

    /**
     * Add encrypted field configuration
     */
    public function addEncryptedField(string $table, string $field, string $keyPurpose = 'encryption'): void
    {
        if (!isset($this->encryptedFields[$table])) {
            $this->encryptedFields[$table] = [];
        }

        if (!in_array($field, $this->encryptedFields[$table])) {
            $this->encryptedFields[$table][] = $field;
        }
    }

    /**
     * Remove encrypted field configuration
     */
    public function removeEncryptedField(string $table, string $field): void
    {
        if (isset($this->encryptedFields[$table])) {
            $this->encryptedFields[$table] = array_filter(
                $this->encryptedFields[$table],
                fn($f) => $f !== $field
            );
        }
    }

    /**
     * Encrypt existing data in database
     */
    public function encryptExistingData(string $table, string $field): int
    {
        if (!$this->isFieldEncrypted($table, $field)) {
            throw new Exception("Field {$table}.{$field} is not configured for encryption");
        }

        try {
            // Get all rows with unencrypted data
            $stmt = $this->pdo->prepare("SELECT id, {$field} FROM {$table} WHERE {$field} IS NOT NULL");
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $updatedCount = 0;
            foreach ($rows as $row) {
                // Skip if already encrypted (simple heuristic)
                if (strpos($row[$field], 'ey') === 0) { // Base64 starts with 'ey'
                    continue;
                }

                $encryptedValue = $this->encryptForStorage($table, $field, $row[$field]);

                $updateStmt = $this->pdo->prepare("UPDATE {$table} SET {$field} = ? WHERE id = ?");
                $updateStmt->execute([$encryptedValue, $row['id']]);
                $updatedCount++;
            }

            return $updatedCount;

        } catch (Exception $e) {
            throw new Exception("Failed to encrypt existing data: " . $e->getMessage());
        }
    }

    /**
     * Decrypt all data in database (for migration/rollback)
     */
    public function decryptExistingData(string $table, string $field): int
    {
        if (!$this->isFieldEncrypted($table, $field)) {
            throw new Exception("Field {$table}.{$field} is not configured for encryption");
        }

        try {
            // Get all rows with encrypted data
            $stmt = $this->pdo->prepare("SELECT id, {$field} FROM {$table} WHERE {$field} IS NOT NULL");
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $updatedCount = 0;
            foreach ($rows as $row) {
                // Skip if not encrypted
                if (strpos($row[$field], 'ey') !== 0) {
                    continue;
                }

                $decryptedValue = $this->decryptFromStorage($table, $field, $row[$field]);

                $updateStmt = $this->pdo->prepare("UPDATE {$table} SET {$field} = ? WHERE id = ?");
                $updateStmt->execute([$decryptedValue, $row['id']]);
                $updatedCount++;
            }

            return $updatedCount;

        } catch (Exception $e) {
            throw new Exception("Failed to decrypt existing data: " . $e->getMessage());
        }
    }

    /**
     * Get encryption statistics
     */
    public function getEncryptionStats(): array
    {
        $stats = [];

        foreach ($this->encryptedFields as $table => $fields) {
            $stats[$table] = [];

            foreach ($fields as $field) {
                try {
                    $stmt = $this->pdo->prepare("SELECT COUNT(*) as total, COUNT({$field}) as non_null FROM {$table}");
                    $stmt->execute();
                    $result = $stmt->fetch(PDO::FETCH_ASSOC);

                    $stats[$table][$field] = [
                        'total_rows' => (int)$result['total'],
                        'non_null_values' => (int)$result['non_null'],
                        'encrypted' => true
                    ];
                } catch (Exception $e) {
                    $stats[$table][$field] = [
                        'error' => $e->getMessage(),
                        'encrypted' => true
                    ];
                }
            }
        }

        return $stats;
    }

    /**
     * Validate encryption integrity
     */
    public function validateEncryptionIntegrity(string $table, string $field): array
    {
        if (!$this->isFieldEncrypted($table, $field)) {
            return ['valid' => false, 'error' => 'Field not configured for encryption'];
        }

        try {
            $stmt = $this->pdo->prepare("SELECT id, {$field} FROM {$table} WHERE {$field} IS NOT NULL LIMIT 10");
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $validCount = 0;
            $errors = [];

            foreach ($rows as $row) {
                try {
                    $this->decryptFromStorage($table, $field, $row[$field]);
                    $validCount++;
                } catch (Exception $e) {
                    $errors[] = "Row {$row['id']}: " . $e->getMessage();
                }
            }

            return [
                'valid' => count($errors) === 0,
                'total_checked' => count($rows),
                'valid_count' => $validCount,
                'errors' => $errors
            ];

        } catch (Exception $e) {
            return ['valid' => false, 'error' => $e->getMessage()];
        }
    }
}