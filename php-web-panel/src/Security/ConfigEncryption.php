<?php
/**
 * BlackNet v2 - Configuration Encryption Manager
 *
 * Secure encryption/decryption of configuration files
 */

namespace BlackNet\Security;

use Exception;
use BlackNet\Logging\Logger;

class ConfigEncryption
{
    /** @var KeyManager */
    private KeyManager $keyManager;

    /** @var Logger */
    private Logger $logger;

    /** @var array */
    private array $config;

    /** @var array */
    private array $sensitiveKeys = [
        'password', 'secret', 'key', 'token', 'api_key', 'database',
        'encryption_key', 'jwt_secret', 'master_key', 'private_key',
        'certificate', 'ssl_key', 'db_password', 'redis_password'
    ];

    /**
     * ConfigEncryption constructor
     */
    public function __construct(KeyManager $keyManager, Logger $logger, array $config = [])
    {
        $this->keyManager = $keyManager;
        $this->logger = $logger;
        $this->config = array_merge([
            'config_path' => __DIR__ . '/../../config',
            'backup_path' => __DIR__ . '/../../config/backups',
            'auto_encrypt' => true,
            'auto_decrypt' => true,
            'file_extension' => '.enc'
        ], $config);

        $this->ensureBackupDirectory();
    }

    /**
     * Ensure backup directory exists
     */
    private function ensureBackupDirectory(): void
    {
        if (!is_dir($this->config['backup_path'])) {
            mkdir($this->config['backup_path'], 0700, true);
        }
    }

    /**
     * Encrypt configuration file
     */
    public function encryptConfigFile(string $filePath): bool
    {
        try {
            if (!file_exists($filePath)) {
                throw new Exception("Configuration file not found: {$filePath}");
            }

            // Create backup
            $this->createBackup($filePath);

            // Read and parse configuration
            $configData = $this->readConfigFile($filePath);

            // Encrypt sensitive data
            $encryptedData = $this->encryptConfigData($configData);

            // Write encrypted configuration
            $encryptedFilePath = $filePath . $this->config['file_extension'];
            $this->writeConfigFile($encryptedFilePath, $encryptedData);

            // Remove original file
            unlink($filePath);

            $this->logger->info("Configuration file encrypted successfully", [
                'file' => basename($filePath),
                'encrypted_file' => basename($encryptedFilePath)
            ]);

            return true;

        } catch (Exception $e) {
            $this->logger->error("Failed to encrypt configuration file", [
                'file' => basename($filePath),
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Decrypt configuration file
     */
    public function decryptConfigFile(string $encryptedFilePath): bool
    {
        try {
            if (!file_exists($encryptedFilePath)) {
                throw new Exception("Encrypted configuration file not found: {$encryptedFilePath}");
            }

            // Read encrypted configuration
            $encryptedData = $this->readConfigFile($encryptedFilePath);

            // Decrypt configuration data
            $configData = $this->decryptConfigData($encryptedData);

            // Write decrypted configuration
            $originalFilePath = str_replace($this->config['file_extension'], '', $encryptedFilePath);
            $this->writeConfigFile($originalFilePath, $configData);

            // Remove encrypted file
            unlink($encryptedFilePath);

            $this->logger->info("Configuration file decrypted successfully", [
                'file' => basename($originalFilePath),
                'encrypted_file' => basename($encryptedFilePath)
            ]);

            return true;

        } catch (Exception $e) {
            $this->logger->error("Failed to decrypt configuration file", [
                'file' => basename($encryptedFilePath),
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Read configuration file
     */
    private function readConfigFile(string $filePath): array
    {
        $extension = pathinfo($filePath, PATHINFO_EXTENSION);

        switch ($extension) {
            case 'json':
                return json_decode(file_get_contents($filePath), true) ?: [];
            case 'php':
                return include $filePath;
            case 'ini':
                return parse_ini_file($filePath, true) ?: [];
            case 'yaml':
            case 'yml':
                return yaml_parse_file($filePath) ?: [];
            default:
                throw new Exception("Unsupported configuration file format: {$extension}");
        }
    }

    /**
     * Write configuration file
     */
    private function writeConfigFile(string $filePath, array $data): void
    {
        $extension = pathinfo($filePath, PATHINFO_EXTENSION);

        switch ($extension) {
            case 'json':
                file_put_contents($filePath, json_encode($data, JSON_PRETTY_PRINT));
                break;
            case 'php':
                $content = "<?php\nreturn " . var_export($data, true) . ";\n";
                file_put_contents($filePath, $content);
                break;
            case 'ini':
                $content = '';
                foreach ($data as $section => $values) {
                    if (is_array($values)) {
                        $content .= "[{$section}]\n";
                        foreach ($values as $key => $value) {
                            $content .= "{$key} = {$value}\n";
                        }
                    } else {
                        $content .= "{$section} = {$values}\n";
                    }
                    $content .= "\n";
                }
                file_put_contents($filePath, $content);
                break;
            default:
                throw new Exception("Unsupported configuration file format: {$extension}");
        }

        // Set secure permissions
        chmod($filePath, 0600);
    }

    /**
     * Encrypt configuration data
     */
    private function encryptConfigData(array $data): array
    {
        $encryptedData = [];

        foreach ($data as $key => $value) {
            if ($this->isSensitiveKey($key)) {
                if (is_string($value)) {
                    $encryptedData[$key] = $this->keyManager->encrypt($value, 'config');
                } elseif (is_array($value)) {
                    $encryptedData[$key] = $this->encryptConfigData($value);
                } else {
                    $encryptedData[$key] = $value;
                }
            } else {
                if (is_array($value)) {
                    $encryptedData[$key] = $this->encryptConfigData($value);
                } else {
                    $encryptedData[$key] = $value;
                }
            }
        }

        return $encryptedData;
    }

    /**
     * Decrypt configuration data
     */
    private function decryptConfigData(array $data): array
    {
        $decryptedData = [];

        foreach ($data as $key => $value) {
            if ($this->isSensitiveKey($key)) {
                if (is_string($value) && $this->isEncrypted($value)) {
                    $decryptedData[$key] = $this->keyManager->decrypt($value, 'config');
                } elseif (is_array($value)) {
                    $decryptedData[$key] = $this->decryptConfigData($value);
                } else {
                    $decryptedData[$key] = $value;
                }
            } else {
                if (is_array($value)) {
                    $decryptedData[$key] = $this->decryptConfigData($value);
                } else {
                    $decryptedData[$key] = $value;
                }
            }
        }

        return $decryptedData;
    }

    /**
     * Check if key contains sensitive data
     */
    private function isSensitiveKey(string $key): bool
    {
        $keyLower = strtolower($key);
        foreach ($this->sensitiveKeys as $sensitiveKey) {
            if (strpos($keyLower, $sensitiveKey) !== false) {
                return true;
            }
        }
        return false;
    }

    /**
     * Check if data is encrypted
     */
    private function isEncrypted(string $data): bool
    {
        // Simple heuristic: encrypted data starts with base64 pattern
        return preg_match('/^[A-Za-z0-9+\/]+=*$/', $data) && strlen($data) > 32;
    }

    /**
     * Create backup of configuration file
     */
    private function createBackup(string $filePath): void
    {
        $backupFile = $this->config['backup_path'] . '/' .
                     basename($filePath) . '.' . date('Y-m-d_H-i-s') . '.backup';

        if (!copy($filePath, $backupFile)) {
            throw new Exception("Failed to create backup: {$backupFile}");
        }

        $this->logger->debug("Configuration backup created", [
            'original' => basename($filePath),
            'backup' => basename($backupFile)
        ]);
    }

    /**
     * Restore configuration from backup
     */
    public function restoreFromBackup(string $filePath, string $backupTimestamp): bool
    {
        try {
            $backupFile = $this->config['backup_path'] . '/' .
                         basename($filePath) . '.' . $backupTimestamp . '.backup';

            if (!file_exists($backupFile)) {
                throw new Exception("Backup file not found: {$backupFile}");
            }

            if (!copy($backupFile, $filePath)) {
                throw new Exception("Failed to restore from backup");
            }

            $this->logger->info("Configuration restored from backup", [
                'file' => basename($filePath),
                'backup' => basename($backupFile)
            ]);

            return true;

        } catch (Exception $e) {
            $this->logger->error("Failed to restore configuration from backup", [
                'file' => basename($filePath),
                'backup_timestamp' => $backupTimestamp,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * List available backups
     */
    public function listBackups(string $fileName = null): array
    {
        $backups = [];
        $files = glob($this->config['backup_path'] . '/*.backup');

        foreach ($files as $file) {
            $baseName = basename($file);

            if ($fileName && !str_starts_with($baseName, $fileName . '.')) {
                continue;
            }

            $parts = explode('.', $baseName);
            if (count($parts) >= 3) {
                $timestamp = $parts[count($parts) - 2];
                $originalFile = implode('.', array_slice($parts, 0, -2));

                $backups[] = [
                    'original_file' => $originalFile,
                    'backup_file' => $baseName,
                    'timestamp' => $timestamp,
                    'created_at' => date('c', strtotime(str_replace('_', ' ', $timestamp))),
                    'size' => filesize($file)
                ];
            }
        }

        return $backups;
    }

    /**
     * Clean up old backups
     */
    public function cleanupOldBackups(int $daysToKeep = 30): int
    {
        $cutoffTime = time() - ($daysToKeep * 24 * 60 * 60);
        $deletedCount = 0;

        $backups = $this->listBackups();

        foreach ($backups as $backup) {
            $backupTime = strtotime($backup['created_at']);

            if ($backupTime < $cutoffTime) {
                $backupPath = $this->config['backup_path'] . '/' . $backup['backup_file'];

                if (unlink($backupPath)) {
                    $deletedCount++;
                }
            }
        }

        if ($deletedCount > 0) {
            $this->logger->info("Old configuration backups cleaned up", [
                'deleted_count' => $deletedCount,
                'days_kept' => $daysToKeep
            ]);
        }

        return $deletedCount;
    }

    /**
     * Encrypt all configuration files in directory
     */
    public function encryptAllConfigs(string $directory = null): array
    {
        $directory = $directory ?? $this->config['config_path'];
        $results = [];

        $files = glob($directory . '/*.{json,php,ini,yaml,yml}', GLOB_BRACE);

        foreach ($files as $file) {
            if (!str_ends_with($file, $this->config['file_extension'])) {
                $results[basename($file)] = $this->encryptConfigFile($file);
            }
        }

        return $results;
    }

    /**
     * Decrypt all configuration files in directory
     */
    public function decryptAllConfigs(string $directory = null): array
    {
        $directory = $directory ?? $this->config['config_path'];
        $results = [];

        $files = glob($directory . '/*' . $this->config['file_extension']);

        foreach ($files as $file) {
            $results[basename($file)] = $this->decryptConfigFile($file);
        }

        return $results;
    }

    /**
     * Get configuration file status
     */
    public function getConfigStatus(string $directory = null): array
    {
        $directory = $directory ?? $this->config['config_path'];
        $status = [
            'total_files' => 0,
            'encrypted_files' => 0,
            'decrypted_files' => 0,
            'files' => []
        ];

        $allFiles = glob($directory . '/*.{json,php,ini,yaml,yml}', GLOB_BRACE);
        $encryptedFiles = glob($directory . '/*' . $this->config['file_extension']);

        foreach ($allFiles as $file) {
            $baseName = basename($file);
            $status['total_files']++;
            $status['decrypted_files']++;
            $status['files'][$baseName] = [
                'status' => 'decrypted',
                'size' => filesize($file),
                'modified' => date('c', filemtime($file))
            ];
        }

        foreach ($encryptedFiles as $file) {
            $baseName = str_replace($this->config['file_extension'], '', basename($file));
            $status['total_files']++;
            $status['encrypted_files']++;
            $status['files'][$baseName] = [
                'status' => 'encrypted',
                'size' => filesize($file),
                'modified' => date('c', filemtime($file))
            ];
        }

        return $status;
    }

    /**
     * Add sensitive key pattern
     */
    public function addSensitiveKey(string $key): void
    {
        if (!in_array($key, $this->sensitiveKeys)) {
            $this->sensitiveKeys[] = $key;
        }
    }

    /**
     * Remove sensitive key pattern
     */
    public function removeSensitiveKey(string $key): void
    {
        $this->sensitiveKeys = array_filter(
            $this->sensitiveKeys,
            fn($k) => $k !== $key
        );
    }

    /**
     * Get sensitive keys
     */
    public function getSensitiveKeys(): array
    {
        return $this->sensitiveKeys;
    }

    /**
     * Validate configuration integrity
     */
    public function validateConfigIntegrity(string $filePath): array
    {
        try {
            if (!file_exists($filePath)) {
                return ['valid' => false, 'error' => 'File not found'];
            }

            $data = $this->readConfigFile($filePath);

            // Check for required structure
            if (!is_array($data)) {
                return ['valid' => false, 'error' => 'Invalid configuration format'];
            }

            // Check for encrypted sensitive data
            $encryptedCount = 0;
            $decryptedCount = 0;

            array_walk_recursive($data, function($value, $key) use (&$encryptedCount, &$decryptedCount) {
                if ($this->isSensitiveKey($key)) {
                    if (is_string($value)) {
                        if ($this->isEncrypted($value)) {
                            $encryptedCount++;
                        } else {
                            $decryptedCount++;
                        }
                    }
                }
            });

            return [
                'valid' => true,
                'encrypted_sensitive_fields' => $encryptedCount,
                'decrypted_sensitive_fields' => $decryptedCount,
                'total_fields' => count($data, COUNT_RECURSIVE) - count($data)
            ];

        } catch (Exception $e) {
            return ['valid' => false, 'error' => $e->getMessage()];
        }
    }
}