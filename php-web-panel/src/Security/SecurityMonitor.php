<?php
/**
 * BlackNet v2 - Security Monitoring System
 *
 * Comprehensive security monitoring and alerting system
 */

namespace BlackNet\Security;

use BlackNet\Logging\Logger;
use Exception;
use DateTime;
use DateTimeZone;

class SecurityMonitor
{
    /** @var Logger */
    private Logger $logger;

    /** @var array */
    private array $config;

    /** @var array */
    private array $alertRules = [];

    /** @var array */
    private array $eventBuffer = [];

    /** @var int */
    private int $bufferSize = 1000;

    /** @var array */
    private array $securityMetrics = [];

    /**
     * SecurityMonitor constructor
     */
    public function __construct(Logger $logger, array $config = [])
    {
        $this->logger = $logger;
        $this->config = array_merge([
            'enable_real_time_monitoring' => true,
            'alert_thresholds' => [
                'failed_logins_per_hour' => 5,
                'suspicious_ips_per_hour' => 10,
                'api_errors_per_minute' => 20,
                'unusual_traffic_spike' => 3.0 // 3x normal traffic
            ],
            'monitoring_window_minutes' => 60,
            'alert_cooldown_minutes' => 15,
            'max_alerts_per_hour' => 50,
            'log_security_events' => true,
            'enable_ip_blocking' => false,
            'block_duration_minutes' => 30
        ], $config);

        $this->initializeAlertRules();
        $this->initializeMetrics();
    }

    /**
     * Initialize alert rules
     */
    private function initializeAlertRules(): void
    {
        $this->alertRules = [
            'brute_force_attack' => [
                'condition' => function($event) {
                    return $event['type'] === 'authentication_failure' &&
                           $this->checkBruteForcePattern($event);
                },
                'severity' => 'high',
                'message' => 'Brute force attack detected from IP: {ip}',
                'actions' => ['log', 'alert', 'block_ip']
            ],
            'suspicious_login_pattern' => [
                'condition' => function($event) {
                    return $event['type'] === 'authentication_success' &&
                           $this->checkSuspiciousLoginPattern($event);
                },
                'severity' => 'medium',
                'message' => 'Suspicious login pattern detected for user: {user_id}',
                'actions' => ['log', 'alert', 'flag_user']
            ],
            'unusual_api_usage' => [
                'condition' => function($event) {
                    return $event['type'] === 'api_request' &&
                           $this->checkUnusualApiUsage($event);
                },
                'severity' => 'medium',
                'message' => 'Unusual API usage detected from client: {client_id}',
                'actions' => ['log', 'alert', 'throttle_client']
            ],
            'data_exfiltration_attempt' => [
                'condition' => function($event) {
                    return $event['type'] === 'data_access' &&
                           $this->checkDataExfiltrationAttempt($event);
                },
                'severity' => 'high',
                'message' => 'Potential data exfiltration attempt detected',
                'actions' => ['log', 'alert', 'block_access']
            ],
            'encryption_key_access' => [
                'condition' => function($event) {
                    return $event['type'] === 'key_access' &&
                           $this->checkEncryptionKeyAccess($event);
                },
                'severity' => 'critical',
                'message' => 'Unauthorized encryption key access attempt',
                'actions' => ['log', 'alert', 'lockdown', 'notify_admin']
            ],
            'configuration_change' => [
                'condition' => function($event) {
                    return $event['type'] === 'config_change' &&
                           $this->checkConfigurationChange($event);
                },
                'severity' => 'medium',
                'message' => 'Configuration change detected',
                'actions' => ['log', 'alert', 'backup_config']
            ]
        ];
    }

    /**
     * Initialize security metrics
     */
    private function initializeMetrics(): void
    {
        $this->securityMetrics = [
            'authentication' => [
                'total_attempts' => 0,
                'successful_logins' => 0,
                'failed_logins' => 0,
                'brute_force_attempts' => 0,
                'suspicious_patterns' => 0
            ],
            'api' => [
                'total_requests' => 0,
                'error_responses' => 0,
                'unusual_patterns' => 0,
                'rate_limit_hits' => 0
            ],
            'network' => [
                'unique_ips' => [],
                'blocked_ips' => [],
                'traffic_spikes' => 0
            ],
            'encryption' => [
                'key_rotations' => 0,
                'encryption_failures' => 0,
                'decryption_failures' => 0
            ],
            'system' => [
                'security_alerts' => 0,
                'configuration_changes' => 0,
                'backup_operations' => 0
            ]
        ];
    }

    /**
     * Log security event
     */
    public function logSecurityEvent(string $type, array $data = []): void
    {
        $event = array_merge($data, [
            'type' => $type,
            'timestamp' => (new DateTime('now', new DateTimeZone('UTC')))->format('c'),
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
            'session_id' => session_id(),
            'user_id' => $_SERVER['USER_ID'] ?? null,
            'client_id' => $_SERVER['CLIENT_ID'] ?? null
        ]);

        // Add to buffer
        $this->eventBuffer[] = $event;

        // Maintain buffer size
        if (count($this->eventBuffer) > $this->bufferSize) {
            array_shift($this->eventBuffer);
        }

        // Update metrics
        $this->updateMetrics($event);

        // Check alert rules
        $this->checkAlertRules($event);

        // Log to system log
        if ($this->config['log_security_events']) {
            $this->logger->warning("Security Event: {$type}", $event);
        }
    }

    /**
     * Update security metrics
     */
    private function updateMetrics(array $event): void
    {
        switch ($event['type']) {
            case 'authentication_success':
                $this->securityMetrics['authentication']['successful_logins']++;
                break;
            case 'authentication_failure':
                $this->securityMetrics['authentication']['failed_logins']++;
                break;
            case 'brute_force_detected':
                $this->securityMetrics['authentication']['brute_force_attempts']++;
                break;
            case 'api_request':
                $this->securityMetrics['api']['total_requests']++;
                break;
            case 'api_error':
                $this->securityMetrics['api']['error_responses']++;
                break;
            case 'encryption_failure':
                $this->securityMetrics['encryption']['encryption_failures']++;
                break;
            case 'decryption_failure':
                $this->securityMetrics['encryption']['decryption_failures']++;
                break;
        }

        // Track unique IPs
        $ip = $event['ip'] ?? 'unknown';
        if (!in_array($ip, $this->securityMetrics['network']['unique_ips'])) {
            $this->securityMetrics['network']['unique_ips'][] = $ip;
        }
    }

    /**
     * Check alert rules
     */
    private function checkAlertRules(array $event): void
    {
        foreach ($this->alertRules as $ruleName => $rule) {
            if ($rule['condition']($event)) {
                $this->triggerAlert($ruleName, $rule, $event);
            }
        }
    }

    /**
     * Trigger security alert
     */
    private function triggerAlert(string $ruleName, array $rule, array $event): void
    {
        $alert = [
            'rule' => $ruleName,
            'severity' => $rule['severity'],
            'message' => $this->formatAlertMessage($rule['message'], $event),
            'event' => $event,
            'timestamp' => (new DateTime('now', new DateTimeZone('UTC')))->format('c'),
            'actions_taken' => []
        ];

        // Execute alert actions
        foreach ($rule['actions'] as $action) {
            $alert['actions_taken'][] = $this->executeAlertAction($action, $event);
        }

        // Log alert
        $this->logger->error("Security Alert: {$ruleName}", $alert);

        // Update metrics
        $this->securityMetrics['system']['security_alerts']++;

        // Send real-time alert if enabled
        if ($this->config['enable_real_time_monitoring']) {
            $this->sendRealTimeAlert($alert);
        }
    }

    /**
     * Execute alert action
     */
    private function executeAlertAction(string $action, array $event): string
    {
        switch ($action) {
            case 'log':
                return 'Logged to security log';

            case 'alert':
                return 'Alert notification sent';

            case 'block_ip':
                if ($this->config['enable_ip_blocking']) {
                    $ip = $event['ip'] ?? 'unknown';
                    $this->blockIp($ip);
                    return "IP {$ip} blocked";
                }
                return 'IP blocking disabled';

            case 'flag_user':
                $userId = $event['user_id'] ?? 'unknown';
                $this->flagUser($userId);
                return "User {$userId} flagged";

            case 'throttle_client':
                $clientId = $event['client_id'] ?? 'unknown';
                $this->throttleClient($clientId);
                return "Client {$clientId} throttled";

            case 'lockdown':
                $this->initiateLockdown();
                return 'System lockdown initiated';

            case 'notify_admin':
                $this->notifyAdministrators($event);
                return 'Administrators notified';

            case 'backup_config':
                $this->backupConfiguration();
                return 'Configuration backed up';

            default:
                return "Unknown action: {$action}";
        }
    }

    /**
     * Format alert message with event data
     */
    private function formatAlertMessage(string $message, array $event): string
    {
        foreach ($event as $key => $value) {
            $message = str_replace("{{$key}}", $value, $message);
        }
        return $message;
    }

    /**
     * Check for brute force attack pattern
     */
    private function checkBruteForcePattern(array $event): bool
    {
        $ip = $event['ip'] ?? 'unknown';
        $recentFailures = $this->getRecentEvents('authentication_failure', 300, $ip); // 5 minutes

        return count($recentFailures) >= $this->config['alert_thresholds']['failed_logins_per_hour'];
    }

    /**
     * Check for suspicious login pattern
     */
    private function checkSuspiciousLoginPattern(array $event): bool
    {
        $userId = $event['user_id'] ?? 'unknown';
        $ip = $event['ip'] ?? 'unknown';

        // Check for multiple IPs in short time
        $recentLogins = $this->getRecentEvents('authentication_success', 3600, null, $userId); // 1 hour
        $uniqueIps = array_unique(array_column($recentLogins, 'ip'));

        return count($uniqueIps) >= 3; // Login from 3+ different IPs in 1 hour
    }

    /**
     * Check for unusual API usage
     */
    private function checkUnusualApiUsage(array $event): bool
    {
        $clientId = $event['client_id'] ?? 'unknown';

        // Check API request rate
        $recentRequests = $this->getRecentEvents('api_request', 60, null, null, $clientId); // 1 minute

        return count($recentRequests) >= $this->config['alert_thresholds']['api_errors_per_minute'];
    }

    /**
     * Check for data exfiltration attempt
     */
    private function checkDataExfiltrationAttempt(array $event): bool
    {
        // Check for large data requests or unusual patterns
        $dataSize = $event['data_size'] ?? 0;
        $requestType = $event['request_type'] ?? 'unknown';

        return $dataSize > 1000000 && in_array($requestType, ['export', 'download', 'backup']);
    }

    /**
     * Check encryption key access
     */
    private function checkEncryptionKeyAccess(array $event): bool
    {
        $userId = $event['user_id'] ?? 'unknown';
        $accessType = $event['access_type'] ?? 'unknown';

        // Only admins should access encryption keys
        return !in_array($accessType, ['admin', 'system']) ||
               !preg_match('/^admin_/', $userId);
    }

    /**
     * Check configuration change
     */
    private function checkConfigurationChange(array $event): bool
    {
        $changeType = $event['change_type'] ?? 'unknown';
        $userId = $event['user_id'] ?? 'unknown';

        // Flag suspicious configuration changes
        return in_array($changeType, ['security', 'encryption', 'authentication']) &&
               !preg_match('/^admin_/', $userId);
    }

    /**
     * Get recent security events
     */
    private function getRecentEvents(
        string $type,
        int $timeWindowSeconds = 300,
        string $ip = null,
        string $userId = null,
        string $clientId = null
    ): array {
        $cutoffTime = time() - $timeWindowSeconds;
        $matchingEvents = [];

        foreach ($this->eventBuffer as $event) {
            $eventTime = strtotime($event['timestamp']);

            if ($eventTime < $cutoffTime) {
                continue;
            }

            if ($event['type'] !== $type) {
                continue;
            }

            if ($ip && ($event['ip'] ?? 'unknown') !== $ip) {
                continue;
            }

            if ($userId && ($event['user_id'] ?? 'unknown') !== $userId) {
                continue;
            }

            if ($clientId && ($event['client_id'] ?? 'unknown') !== $clientId) {
                continue;
            }

            $matchingEvents[] = $event;
        }

        return $matchingEvents;
    }

    /**
     * Block IP address
     */
    private function blockIp(string $ip): void
    {
        $this->securityMetrics['network']['blocked_ips'][] = [
            'ip' => $ip,
            'blocked_at' => (new DateTime('now', new DateTimeZone('UTC')))->format('c'),
            'duration_minutes' => $this->config['block_duration_minutes']
        ];

        // In production, this would add to firewall rules or cache
        $this->logger->warning("IP blocked: {$ip}");
    }

    /**
     * Flag user account
     */
    private function flagUser(string $userId): void
    {
        // In production, this would update user account status
        $this->logger->warning("User flagged for suspicious activity: {$userId}");
    }

    /**
     * Throttle client
     */
    private function throttleClient(string $clientId): void
    {
        // In production, this would implement rate limiting
        $this->logger->warning("Client throttled: {$clientId}");
    }

    /**
     * Initiate system lockdown
     */
    private function initiateLockdown(): void
    {
        // In production, this would disable non-essential services
        $this->logger->critical("System lockdown initiated");
    }

    /**
     * Notify administrators
     */
    private function notifyAdministrators(array $event): void
    {
        // In production, this would send email/SMS notifications
        $this->logger->critical("Administrator notification sent for security event");
    }

    /**
     * Backup configuration
     */
    private function backupConfiguration(): void
    {
        $this->securityMetrics['system']['backup_operations']++;
        $this->logger->info("Configuration backup initiated");
    }

    /**
     * Send real-time alert
     */
    private function sendRealTimeAlert(array $alert): void
    {
        // In production, this would send to monitoring systems like PagerDuty, Slack, etc.
        $this->logger->critical("Real-time alert sent", $alert);
    }

    /**
     * Get security metrics
     */
    public function getSecurityMetrics(): array
    {
        return array_merge($this->securityMetrics, [
            'buffer_size' => count($this->eventBuffer),
            'alert_rules_count' => count($this->alertRules),
            'monitoring_enabled' => $this->config['enable_real_time_monitoring'],
            'ip_blocking_enabled' => $this->config['enable_ip_blocking']
        ]);
    }


    /**
     * Get active alerts
     */
    public function getActiveAlerts(): array
    {
        // In production, this would check active alert status
        return [];
    }

    /**
     * Clear security metrics
     */
    public function clearMetrics(): void
    {
        $this->initializeMetrics();
    }

    /**
     * Export security report
     */
    public function exportSecurityReport(): array
    {
        return [
            'generated_at' => (new DateTime('now', new DateTimeZone('UTC')))->format('c'),
            'monitoring_period' => $this->config['monitoring_window_minutes'] . ' minutes',
            'metrics' => $this->getSecurityMetrics(),
            'recent_events' => $this->getRecentEvents(50),
            'active_alerts' => $this->getActiveAlerts(),
            'alert_rules' => array_keys($this->alertRules),
            'configuration' => $this->config
        ];
    }

    /**
     * Check system security health
     */
    public function checkSecurityHealth(): array
    {
        $health = [
            'status' => 'healthy',
            'issues' => [],
            'recommendations' => []
        ];

        // Check failed login rate
        $totalAuth = $this->securityMetrics['authentication']['total_attempts'];
        $failedAuth = $this->securityMetrics['authentication']['failed_logins'];

        if ($totalAuth > 0) {
            $failureRate = $failedAuth / $totalAuth;
            if ($failureRate > 0.1) { // 10% failure rate
                $health['issues'][] = 'High authentication failure rate';
                $health['recommendations'][] = 'Investigate authentication failures';
            }
        }

        // Check API error rate
        $totalApi = $this->securityMetrics['api']['total_requests'];
        $apiErrors = $this->securityMetrics['api']['error_responses'];

        if ($totalApi > 0) {
            $errorRate = $apiErrors / $totalApi;
            if ($errorRate > 0.05) { // 5% error rate
                $health['issues'][] = 'High API error rate';
                $health['recommendations'][] = 'Investigate API errors';
            }
        }

        // Check for blocked IPs
        if (count($this->securityMetrics['network']['blocked_ips']) > 0) {
            $health['issues'][] = 'IP addresses are being blocked';
            $health['recommendations'][] = 'Review blocked IPs for false positives';
        }

        // Check encryption failures
        $encFailures = $this->securityMetrics['encryption']['encryption_failures'];
        $decFailures = $this->securityMetrics['encryption']['decryption_failures'];

        if ($encFailures > 0 || $decFailures > 0) {
            $health['issues'][] = 'Encryption operation failures detected';
            $health['recommendations'][] = 'Check encryption key integrity';
        }

        // Determine overall status
        if (count($health['issues']) > 2) {
            $health['status'] = 'critical';
        } elseif (count($health['issues']) > 0) {
            $health['status'] = 'warning';
        }

        return $health;
    }
}