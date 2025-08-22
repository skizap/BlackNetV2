<?php
/**
 * BlackNet v2 - Helper Functions
 *
 * Utility functions for common operations
 */

use BlackNet\Application;
use BlackNet\Session\SessionManager;
use BlackNet\Auth\AuthManager;
use BlackNet\View\View;
use BlackNet\Database\Database;
use BlackNet\Logging\Logger;
use BlackNet\Security\CSRF;

/**
 * Get application instance
 */
function app(): Application
{
    return Application::getInstance();
}

/**
 * Get configuration value
 */
function config(string $key = null, $default = null)
{
    return app()->getConfig($key) ?? $default;
}

/**
 * Get service instance
 */
function service(string $service)
{
    return app()->getService($service);
}

/**
 * Get database instance
 */
function db(): Database
{
    return service('database');
}

/**
 * Get session manager
 */
function session(): SessionManager
{
    return service('session');
}

/**
 * Get authentication manager
 */
function auth(): AuthManager
{
    return service('auth');
}

/**
 * Get logger instance
 */
function logger(): Logger
{
    return service('logger');
}

/**
 * Get view instance
 */
function view(): View
{
    return service('view');
}

/**
 * Get CSRF instance
 */
function csrf(): CSRF
{
    return service('csrf');
}

/**
 * Generate CSRF token field for forms
 */
function csrf_field(): string
{
    $token = csrf()->generateToken();
    return '<input type="hidden" name="_token" value="' . htmlspecialchars($token) . '">';
}

/**
 * Get current user
 */
function user()
{
    return auth()->user();
}

/**
 * Check if user is authenticated
 */
function authenticated(): bool
{
    return auth()->check();
}

/**
 * Check if user has specific role
 */
function hasRole(string $role): bool
{
    $user = user();
    return $user && $user->role === $role;
}

/**
 * Check if user is admin
 */
function isAdmin(): bool
{
    return hasRole('admin');
}

/**
 * Check if user is analyst
 */
function isAnalyst(): bool
{
    return hasRole('analyst') || isAdmin();
}

/**
 * Generate URL for named route
 */
function route(string $name, array $params = []): string
{
    // This would be implemented in the router
    return config('app.url') . '/' . $name;
}

/**
 * Generate asset URL
 */
function asset(string $path): string
{
    return config('app.url') . '/assets/' . ltrim($path, '/');
}

/**
 * Generate storage URL
 */
function storage(string $path): string
{
    return config('app.url') . '/storage/' . ltrim($path, '/');
}

/**
 * Escape HTML output
 */
function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

/**
 * Generate random string
 */
function str_random(int $length = 16): string
{
    $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $charactersLength = strlen($characters);
    $randomString = '';

    for ($i = 0; $i < $length; $i++) {
        $randomString .= $characters[random_int(0, $charactersLength - 1)];
    }

    return $randomString;
}

/**
 * Generate secure random bytes
 */
function random_bytes(int $length): string
{
    return random_bytes($length);
}

/**
 * Hash password
 */
function hash_password(string $password): string
{
    return password_hash($password, PASSWORD_ARGON2ID, [
        'memory_cost' => 65536,
        'time_cost' => 4,
        'threads' => 3
    ]);
}

/**
 * Verify password
 */
function verify_password(string $password, string $hash): bool
{
    return password_verify($password, $hash);
}

/**
 * Sanitize input
 */
function sanitize(string $input): string
{
    return filter_var($input, FILTER_SANITIZE_FULL_SPECIAL_CHARS);
}

/**
 * Validate email
 */
function is_valid_email(string $email): bool
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Validate URL
 */
function is_valid_url(string $url): bool
{
    return filter_var($url, FILTER_VALIDATE_URL) !== false;
}

/**
 * Get client IP address
 */
function get_client_ip(): string
{
    $headers = [
        'HTTP_CF_CONNECTING_IP',
        'HTTP_CLIENT_IP',
        'HTTP_X_FORWARDED_FOR',
        'HTTP_X_FORWARDED',
        'HTTP_X_CLUSTER_CLIENT_IP',
        'HTTP_FORWARDED_FOR',
        'HTTP_FORWARDED',
        'REMOTE_ADDR'
    ];

    foreach ($headers as $header) {
        if (!empty($_SERVER[$header])) {
            $ip = $_SERVER[$header];

            // Handle comma-separated IPs (e.g., X-Forwarded-For)
            if (strpos($ip, ',') !== false) {
                $ip = trim(explode(',', $ip)[0]);
            }

            // Validate IP
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return $ip;
            }
        }
    }

    return $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
}

/**
 * Get user agent
 */
function get_user_agent(): string
{
    return $_SERVER['HTTP_USER_AGENT'] ?? '';
}

/**
 * Format file size
 */
function format_file_size(int $bytes): string
{
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];

    for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
        $bytes /= 1024;
    }

    return round($bytes, 2) . ' ' . $units[$i];
}

/**
 * Format timestamp
 */
function format_timestamp(string $timestamp, string $format = 'Y-m-d H:i:s'): string
{
    return date($format, strtotime($timestamp));
}

/**
 * Check if request is AJAX
 */
function is_ajax(): bool
{
    return !empty($_SERVER['HTTP_X_REQUESTED_WITH']) &&
           strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
}

/**
 * Check if request is secure (HTTPS)
 */
function is_secure(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
           $_SERVER['SERVER_PORT'] == 443;
}

/**
 * Get request method
 */
function get_method(): string
{
    return $_SERVER['REQUEST_METHOD'];
}

/**
 * Get current URL
 */
function current_url(): string
{
    $protocol = is_secure() ? 'https' : 'http';
    return $protocol . '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
}

/**
 * Redirect to URL
 */
function redirect(string $url, int $status = 302): void
{
    header('Location: ' . $url, true, $status);
    exit;
}

/**
 * Back to previous page
 */
function back(): void
{
    $referer = $_SERVER['HTTP_REFERER'] ?? '/';
    redirect($referer);
}

/**
 * Flash message
 */
function flash(string $key, string $message): void
{
    session()->set('flash.' . $key, $message);
}

/**
 * Get flash message
 */
function get_flash(string $key): ?string
{
    $message = session()->get('flash.' . $key);
    session()->delete('flash.' . $key);
    return $message;
}

/**
 * Old input value
 */
function old(string $key, $default = null)
{
    return session()->get('old.' . $key, $default);
}

/**
 * Set old input values
 */
function set_old(array $data): void
{
    foreach ($data as $key => $value) {
        session()->set('old.' . $key, $value);
    }
}

/**
 * Educational mode warning
 */
function educational_warning(): string
{
    if (config('app.educational_mode', true)) {
        return '<div class="alert alert-warning">
            <strong>Educational Mode:</strong> This system is for cybersecurity education only.
            Any use outside educational environments is strictly prohibited.
        </div>';
    }
    return '';
}

/**
 * Security notice
 */
function security_notice(): string
{
    return '<div class="alert alert-info">
        <strong>Security Notice:</strong> All actions are logged and monitored for educational purposes.
    </div>';
}

/**
 * Log security event
 */
function log_security_event(string $event, array $data = []): void
{
    logger()->info('Security Event: ' . $event, array_merge($data, [
        'ip' => get_client_ip(),
        'user_agent' => get_user_agent(),
        'user_id' => user() ? user()->id : null,
        'timestamp' => date('Y-m-d H:i:s')
    ]));
}

/**
 * Validate input with rules
 */
function validate(array $data, array $rules): array
{
    $errors = [];
    $validator = new BlackNet\Validation\Validator();

    foreach ($rules as $field => $ruleString) {
        $rulesArray = explode('|', $ruleString);

        foreach ($rulesArray as $rule) {
            $ruleParts = explode(':', $rule);
            $ruleName = $ruleParts[0];
            $ruleParams = isset($ruleParts[1]) ? explode(',', $ruleParts[1]) : [];

            if (!$validator->validate($data[$field] ?? null, $ruleName, $ruleParams)) {
                $errors[$field][] = $validator->getErrorMessage($ruleName, $field);
            }
        }
    }

    return $errors;
}