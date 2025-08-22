<?php
/**
 * BlackNet v2 - Admin Settings Controller
 *
 * Handles system settings and configuration for administrators
 */

namespace BlackNet\Controllers\Admin;

use BlackNet\Database\Database;
use BlackNet\Logging\Logger;
use BlackNet\Auth\AuthManager;
use BlackNet\View\View;

class SettingsController
{
    /** @var Database */
    private Database $database;

    /** @var Logger */
    private Logger $logger;

    /** @var AuthManager */
    private AuthManager $auth;

    /** @var View */
    private View $view;

    /**
     * SettingsController constructor
     */
    public function __construct()
    {
        $this->database = service('database');
        $this->logger = service('logger');
        $this->auth = service('auth');
        $this->view = service('view');
    }

    /**
     * Show settings dashboard
     */
    public function index(): string
    {
        $currentUser = $this->auth->user();

        try {
            // Get system settings
            $settings = $this->getSystemSettings();

            // Get system information
            $systemInfo = $this->getSystemInfo();

            // Get recent security events
            $securityEvents = $this->getRecentSecurityEvents();

            return $this->view->render('admin.settings.index', [
                'title' => 'System Settings - BlackNet v2',
                'settings' => $settings,
                'systemInfo' => $systemInfo,
                'securityEvents' => $securityEvents,
                'success' => get_flash('success'),
                'error' => get_flash('error')
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Failed to load settings', [
                'user_id' => $currentUser->id,
                'error' => $e->getMessage()
            ]);

            return $this->view->render('errors.500', [
                'title' => 'Error - BlackNet v2',
                'message' => 'Failed to load system settings'
            ]);
        }
    }

    /**
     * Update system settings
     */
    public function update(): void
    {
        $currentUser = $this->auth->user();

        $settings = [
            'educational_mode' => isset($_POST['educational_mode']),
            'maintenance_mode' => isset($_POST['maintenance_mode']),
            'user_registration' => isset($_POST['user_registration']),
            'email_notifications' => isset($_POST['email_notifications']),
            'max_login_attempts' => (int)($_POST['max_login_attempts'] ?? 5),
            'lockout_time' => (int)($_POST['lockout_time'] ?? 900),
            'session_lifetime' => (int)($_POST['session_lifetime'] ?? 120),
            'rate_limit_requests' => (int)($_POST['rate_limit_requests'] ?? 60),
            'rate_limit_window' => (int)($_POST['rate_limit_window'] ?? 60)
        ];

        // Validate settings
        $errors = [];
        if ($settings['max_login_attempts'] < 1 || $settings['max_login_attempts'] > 20) {
            $errors['max_login_attempts'] = 'Max login attempts must be between 1 and 20';
        }
        if ($settings['lockout_time'] < 60 || $settings['lockout_time'] > 3600) {
            $errors['lockout_time'] = 'Lockout time must be between 60 and 3600 seconds';
        }
        if ($settings['session_lifetime'] < 60 || $settings['session_lifetime'] > 86400) {
            $errors['session_lifetime'] = 'Session lifetime must be between 60 and 86400 seconds';
        }

        if (!empty($errors)) {
            flash('error', 'Please correct the errors below');
            redirect('/admin/settings');
        }

        try {
            // Update settings in database
            foreach ($settings as $key => $value) {
                $this->database->query(
                    "INSERT INTO system_settings (setting_key, setting_value, updated_at)
                     VALUES (?, ?, NOW())
                     ON CONFLICT (setting_key) DO UPDATE SET
                     setting_value = EXCLUDED.setting_value,
                     updated_at = NOW()",
                    [$key, $value]
                );
            }

            // Log settings change
            $this->logger->info('System settings updated by admin', [
                'admin_id' => $currentUser->id,
                'admin_username' => $currentUser->username,
                'settings' => $settings
            ]);

            flash('success', 'Settings updated successfully');
            redirect('/admin/settings');

        } catch (\Exception $e) {
            $this->logger->error('Failed to update settings', [
                'admin_id' => $currentUser->id,
                'error' => $e->getMessage()
            ]);

            flash('error', 'Failed to update settings. Please try again.');
            redirect('/admin/settings');
        }
    }

    /**
     * Clear system cache
     */
    public function clearCache(): void
    {
        $currentUser = $this->auth->user();

        try {
            // Clear various cache files
            $cacheFiles = glob(__DIR__ . '/../../../../storage/cache/*');
            $cleared = 0;

            foreach ($cacheFiles as $file) {
                if (is_file($file) && unlink($file)) {
                    $cleared++;
                }
            }

            // Log cache clearing
            $this->logger->info('System cache cleared by admin', [
                'admin_id' => $currentUser->id,
                'admin_username' => $currentUser->username,
                'files_cleared' => $cleared
            ]);

            flash('success', "Cache cleared successfully. {$cleared} files removed.");
            redirect('/admin/settings');

        } catch (\Exception $e) {
            $this->logger->error('Failed to clear cache', [
                'admin_id' => $currentUser->id,
                'error' => $e->getMessage()
            ]);

            flash('error', 'Failed to clear cache. Please try again.');
            redirect('/admin/settings');
        }
    }

    /**
     * View system logs
     */
    public function logs(): string
    {
        $currentUser = $this->auth->user();

        try {
            $logType = $_GET['type'] ?? 'app';
            $lines = (int)($_GET['lines'] ?? 100);

            $logContent = $this->getLogContent($logType, $lines);

            return $this->view->render('admin.settings.logs', [
                'title' => 'System Logs - BlackNet v2',
                'logType' => $logType,
                'logContent' => $logContent,
                'lines' => $lines
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Failed to load logs', [
                'user_id' => $currentUser->id,
                'error' => $e->getMessage()
            ]);

            return $this->view->render('errors.500', [
                'title' => 'Error - BlackNet v2',
                'message' => 'Failed to load system logs'
            ]);
        }
    }

    /**
     * Get system settings
     */
    private function getSystemSettings(): array
    {
        try {
            $settings = $this->database->select("SELECT setting_key, setting_value FROM system_settings");

            $defaults = [
                'educational_mode' => true,
                'maintenance_mode' => false,
                'user_registration' => true,
                'email_notifications' => false,
                'max_login_attempts' => 5,
                'lockout_time' => 900,
                'session_lifetime' => 120,
                'rate_limit_requests' => 60,
                'rate_limit_window' => 60
            ];

            $result = $defaults;
            foreach ($settings as $setting) {
                $value = $setting['setting_value'];
                // Convert string booleans to actual booleans
                if ($value === 'true') $value = true;
                elseif ($value === 'false') $value = false;
                elseif (is_numeric($value)) $value = (int) $value;

                $result[$setting['setting_key']] = $value;
            }

            return $result;

        } catch (\Exception $e) {
            $this->logger->error('Failed to get system settings', [
                'error' => $e->getMessage()
            ]);

            return [
                'educational_mode' => true,
                'maintenance_mode' => false,
                'user_registration' => true,
                'email_notifications' => false,
                'max_login_attempts' => 5,
                'lockout_time' => 900,
                'session_lifetime' => 120,
                'rate_limit_requests' => 60,
                'rate_limit_window' => 60
            ];
        }
    }

    /**
     * Get system information
     */
    private function getSystemInfo(): array
    {
        return [
            'php_version' => PHP_VERSION,
            'server_software' => $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown',
            'database_version' => $this->database->getVersion(),
            'server_time' => date('Y-m-d H:i:s T'),
            'uptime' => $this->getSystemUptime(),
            'disk_free' => disk_free_space('/'),
            'disk_total' => disk_total_space('/'),
            'memory_usage' => memory_get_usage(true),
            'memory_peak' => memory_get_peak_usage(true)
        ];
    }

    /**
     * Get recent security events
     */
    private function getRecentSecurityEvents(): array
    {
        try {
            return $this->database->select(
                "SELECT action, resource_type, ip_address, user_agent, timestamp
                 FROM audit_logs
                 WHERE action LIKE '%security%' OR action LIKE '%failed%'
                 ORDER BY timestamp DESC
                 LIMIT 10"
            );
        } catch (\Exception $e) {
            return [];
        }
    }

    /**
     * Get system uptime
     */
    private function getSystemUptime(): string
    {
        if (file_exists('/proc/uptime')) {
            $uptime = explode(' ', file_get_contents('/proc/uptime'))[0];
            $days = floor($uptime / 86400);
            $hours = floor(($uptime % 86400) / 3600);
            $minutes = floor(($uptime % 3600) / 60);

            return "{$days}d {$hours}h {$minutes}m";
        }

        return 'Unknown';
    }

    /**
     * Get log content
     */
    private function getLogContent(string $type, int $lines): string
    {
        $logPaths = [
            'app' => __DIR__ . '/../../../../logs/app.log',
            'security' => __DIR__ . '/../../../../logs/security.log',
            'error' => __DIR__ . '/../../../../logs/error.log'
        ];

        $logPath = $logPaths[$type] ?? $logPaths['app'];

        if (!file_exists($logPath)) {
            return "Log file not found: {$logPath}";
        }

        // Get last N lines of the log file
        $command = "tail -n {$lines} {$logPath}";
        $output = shell_exec($command);

        return $output ?: 'Unable to read log file';
    }
}