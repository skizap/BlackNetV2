<?php
/**
 * BlackNet v2 - Secure Logger
 *
 * Comprehensive logging system with security considerations
 */

namespace BlackNet\Logging;

use DateTime;
use DateTimeZone;
use Exception;

class Logger
{
    private const LEVELS = [
        'emergency' => 0,
        'alert' => 1,
        'critical' => 2,
        'error' => 3,
        'warning' => 4,
        'notice' => 5,
        'info' => 6,
        'debug' => 7
    ];

    /** @var string */
    private string $logPath;

    /** @var string */
    private string $minLevel;

    /** @var array */
    private array $config;

    /** @var bool */
    private bool $initialized = false;

    /**
     * Logger constructor
     */
    public function __construct(array $config)
    {
        $this->config = $config;
        $this->logPath = $config['log_path'] ?? __DIR__ . '/../../logs/app.log';
        $this->minLevel = $config['min_level'] ?? 'info';

        $this->initialize();
    }

    /**
     * Initialize logger
     */
    private function initialize(): void
    {
        if ($this->initialized) {
            return;
        }

        // Create log directory if it doesn't exist
        $logDir = dirname($this->logPath);
        if (!is_dir($logDir)) {
            mkdir($logDir, 0750, true);
        }

        // Ensure log file is writable
        if (!is_writable($logDir)) {
            throw new Exception("Log directory is not writable: {$logDir}");
        }

        $this->initialized = true;
    }

    /**
     * Log emergency message
     */
    public function emergency(string $message, array $context = []): void
    {
        $this->log('emergency', $message, $context);
    }

    /**
     * Log alert message
     */
    public function alert(string $message, array $context = []): void
    {
        $this->log('alert', $message, $context);
    }

    /**
     * Log critical message
     */
    public function critical(string $message, array $context = []): void
    {
        $this->log('critical', $message, $context);
    }

    /**
     * Log error message
     */
    public function error(string $message, array $context = []): void
    {
        $this->log('error', $message, $context);
    }

    /**
     * Log warning message
     */
    public function warning(string $message, array $context = []): void
    {
        $this->log('warning', $message, $context);
    }

    /**
     * Log notice message
     */
    public function notice(string $message, array $context = []): void
    {
        $this->log('notice', $message, $context);
    }

    /**
     * Log info message
     */
    public function info(string $message, array $context = []): void
    {
        $this->log('info', $message, $context);
    }

    /**
     * Log debug message
     */
    public function debug(string $message, array $context = []): void
    {
        $this->log('debug', $message, $context);
    }

    /**
     * Log message with level
     */
    public function log(string $level, string $message, array $context = []): void
    {
        if (!$this->shouldLog($level)) {
            return;
        }

        $entry = $this->formatEntry($level, $message, $context);

        try {
            $this->writeToFile($entry);

            // Also log to system log for critical errors
            if (self::LEVELS[$level] <= self::LEVELS['error']) {
                error_log($entry);
            }

        } catch (Exception $e) {
            // Fallback to system log if file logging fails
            error_log("Logger Error: " . $e->getMessage());
            error_log($entry);
        }
    }

    /**
     * Log security event
     */
    public function security(string $event, array $context = []): void
    {
        $context['security_event'] = true;
        $context['event_type'] = $event;
        $context['ip_address'] = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $context['user_agent'] = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
        $context['timestamp'] = (new DateTime('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');

        $this->warning("Security Event: {$event}", $context);
    }

    /**
     * Log audit event
     */
    public function audit(string $action, array $context = []): void
    {
        $context['audit_event'] = true;
        $context['action'] = $action;
        $context['user_id'] = $context['user_id'] ?? null;
        $context['ip_address'] = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $context['user_agent'] = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
        $context['timestamp'] = (new DateTime('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');

        $this->info("Audit: {$action}", $context);
    }

    /**
     * Check if message should be logged
     */
    private function shouldLog(string $level): bool
    {
        return self::LEVELS[$level] <= self::LEVELS[$this->minLevel];
    }

    /**
     * Format log entry
     */
    private function formatEntry(string $level, string $message, array $context = []): string
    {
        $timestamp = (new DateTime('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
        $pid = getmypid();
        $levelUpper = strtoupper($level);

        // Sanitize context data
        $context = $this->sanitizeContext($context);

        $entry = "[{$timestamp}] [PID:{$pid}] [{$levelUpper}] {$message}";

        if (!empty($context)) {
            $entry .= " " . json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        return $entry . PHP_EOL;
    }

    /**
     * Sanitize context data for logging
     */
    private function sanitizeContext(array $context): array
    {
        $sanitized = [];

        foreach ($context as $key => $value) {
            // Skip sensitive fields
            if ($this->isSensitiveField($key)) {
                $sanitized[$key] = '[REDACTED]';
                continue;
            }

            // Sanitize values
            if (is_string($value)) {
                // Truncate long strings
                if (strlen($value) > 1000) {
                    $value = substr($value, 0, 1000) . '...';
                }
                // Remove newlines and other control characters
                $value = preg_replace('/[\r\n\t]/', ' ', $value);
            } elseif (is_array($value) || is_object($value)) {
                $value = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }

            $sanitized[$key] = $value;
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
            'ssn', 'credit_card', 'api_key', 'auth_token', 'mfa_secret',
            'private_key', 'certificate', 'salt'
        ];

        return in_array(strtolower($key), $sensitiveFields);
    }

    /**
     * Write entry to log file
     */
    private function writeToFile(string $entry): void
    {
        // Rotate log file if it gets too large
        $this->rotateIfNeeded();

        // Write to file with lock
        $fp = fopen($this->logPath, 'a');
        if ($fp) {
            flock($fp, LOCK_EX);
            fwrite($fp, $entry);
            flock($fp, LOCK_UN);
            fclose($fp);
        } else {
            throw new Exception("Cannot open log file: {$this->logPath}");
        }
    }

    /**
     * Rotate log file if needed
     */
    private function rotateIfNeeded(): void
    {
        $maxSize = 10 * 1024 * 1024; // 10MB

        if (!file_exists($this->logPath)) {
            return;
        }

        $size = filesize($this->logPath);
        if ($size < $maxSize) {
            return;
        }

        // Create backup
        $backupPath = $this->logPath . '.' . date('Y-m-d-H-i-s');
        rename($this->logPath, $backupPath);

        // Compress old backup if it exists
        $this->compressOldBackups();
    }

    /**
     * Compress old backup files
     */
    private function compressOldBackups(): void
    {
        $pattern = $this->logPath . '.*';
        $files = glob($pattern);

        foreach ($files as $file) {
            if ($file === $this->logPath) {
                continue;
            }

            // Compress with gzip
            $compressedFile = $file . '.gz';
            if (!file_exists($compressedFile)) {
                $content = file_get_contents($file);
                file_put_contents("compress.zlib://{$compressedFile}", $content);
                unlink($file);
            }
        }
    }

    /**
     * Get log file path
     */
    public function getLogPath(): string
    {
        return $this->logPath;
    }

    /**
     * Get logger statistics
     */
    public function getStats(): array
    {
        $stats = [
            'log_path' => $this->logPath,
            'min_level' => $this->minLevel,
            'initialized' => $this->initialized
        ];

        if (file_exists($this->logPath)) {
            $stats['file_size'] = filesize($this->logPath);
            $stats['file_modified'] = date('Y-m-d H:i:s', filemtime($this->logPath));
        }

        return $stats;
    }

    /**
     * Clean old log files
     */
    public function cleanOldLogs(int $daysToKeep = 30): int
    {
        $pattern = $this->logPath . '.*';
        $files = glob($pattern);
        $deleted = 0;
        $cutoff = time() - ($daysToKeep * 24 * 60 * 60);

        foreach ($files as $file) {
            if ($file === $this->logPath) {
                continue;
            }

            if (filemtime($file) < $cutoff) {
                unlink($file);
                $deleted++;
            }
        }

        return $deleted;
    }
}