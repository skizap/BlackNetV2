<?php
/**
 * BlackNet v2 - Authentication Controller
 *
 * Handles user authentication with security features
 */

namespace BlackNet\Controllers;

use BlackNet\Auth\AuthManager;
use BlackNet\Session\SessionManager;
use BlackNet\View\View;
use BlackNet\Security\RateLimiter;
use BlackNet\Logging\Logger;

class AuthController
{
    /** @var AuthManager */
    private AuthManager $auth;

    /** @var SessionManager */
    private SessionManager $session;

    /** @var View */
    private View $view;

    /** @var RateLimiter */
    private RateLimiter $rateLimiter;

    /** @var Logger */
    private Logger $logger;

    /**
     * AuthController constructor
     */
    public function __construct()
    {
        $this->auth = service('auth');
        $this->session = service('session');
        $this->view = service('view');
        $this->rateLimiter = service('rateLimiter');
        $this->logger = service('logger');
    }

    /**
     * Show login form
     */
    public function showLogin(): string
    {
        // Redirect if already authenticated
        if ($this->auth->check()) {
            redirect('/dashboard');
        }

        // Get flash messages
        $error = get_flash('error');
        $success = get_flash('success');

        return $this->view->render('auth.login', [
            'title' => 'Login - BlackNet v2',
            'error' => $error,
            'success' => $success,
            'educational_mode' => config('app.educational_mode', true)
        ]);
    }

    /**
     * Handle login attempt
     */
    public function login(): void
    {
        // Check rate limiting
        if (!$this->rateLimiter->checkLimit()) {
            flash('error', 'Too many login attempts. Please try again later.');
            redirect('/login');
        }

        // Validate input
        $username = $_POST['username'] ?? '';
        $password = $_POST['password'] ?? '';
        $remember = isset($_POST['remember']);

        $errors = [];

        if (empty($username)) {
            $errors['username'] = 'Username is required';
        }

        if (empty($password)) {
            $errors['password'] = 'Password is required';
        }

        if (!empty($errors)) {
            $this->session->set('old', ['username' => $username]);
            flash('error', 'Please correct the errors below');
            redirect('/login');
        }

        // Get brute force key
        $bruteForceKey = $this->rateLimiter->getBruteForceKey($username);

        // Check brute force protection
        if (!$this->rateLimiter->checkBruteForce($bruteForceKey)) {
            $remainingTime = $this->rateLimiter->getLockTimeRemaining($bruteForceKey);
            flash('error', "Account is locked. Try again in {$remainingTime} seconds.");
            redirect('/login');
        }

        // Attempt authentication
        if ($this->auth->attempt($username, $password, $remember)) {
            // Successful login
            $this->rateLimiter->recordSuccess($bruteForceKey);

            // Check if MFA is required
            if ($this->session->get('mfa_user_id')) {
                redirect('/mfa');
            }

            // Redirect to intended page or dashboard
            $intended = $this->session->get('intended', '/dashboard');
            $this->session->delete('intended');
            redirect($intended);

        } else {
            // Failed login
            $this->rateLimiter->recordFailure($bruteForceKey);

            // Log failed attempt
            $this->logger->warning('Failed login attempt', [
                'username' => $username,
                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
            ]);

            flash('error', 'Invalid username or password');
            redirect('/login');
        }
    }

    /**
     * Show MFA form
     */
    public function showMFA(): string
    {
        if (!$this->session->get('mfa_user_id')) {
            redirect('/login');
        }

        return $this->view->render('auth.mfa', [
            'title' => 'Two-Factor Authentication - BlackNet v2',
            'error' => get_flash('error')
        ]);
    }

    /**
     * Verify MFA token
     */
    public function verifyMFA(): void
    {
        if (!$this->session->get('mfa_user_id')) {
            redirect('/login');
        }

        $token = $_POST['token'] ?? '';

        if (empty($token)) {
            flash('error', 'MFA token is required');
            redirect('/mfa');
        }

        if ($this->auth->verifyMFA($token)) {
            $intended = $this->session->get('intended', '/dashboard');
            $this->session->delete('intended');
            redirect($intended);
        } else {
            flash('error', 'Invalid MFA token');
            redirect('/mfa');
        }
    }

    /**
     * Handle logout
     */
    public function logout(): void
    {
        $this->auth->logout();

        flash('success', 'You have been logged out successfully');
        redirect('/login');
    }

    /**
     * Show registration form
     */
    public function showRegister(): string
    {
        if ($this->auth->check()) {
            redirect('/dashboard');
        }

        return $this->view->render('auth.register', [
            'title' => 'Register - BlackNet v2',
            'error' => get_flash('error'),
            'old' => $this->session->get('old', [])
        ]);
    }

    /**
     * Handle registration
     */
    public function register(): void
    {
        if ($this->auth->check()) {
            redirect('/dashboard');
        }

        // Validate input
        $data = [
            'username' => $_POST['username'] ?? '',
            'email' => $_POST['email'] ?? '',
            'password' => $_POST['password'] ?? '',
            'password_confirmation' => $_POST['password_confirmation'] ?? ''
        ];

        $errors = validate($data, [
            'username' => 'required|username|min:3|max:50',
            'email' => 'required|email',
            'password' => 'required|password|min:8',
            'password_confirmation' => 'required'
        ]);

        // Check password confirmation
        if ($data['password'] !== $data['password_confirmation']) {
            $errors['password_confirmation'] = 'Passwords do not match';
        }

        if (!empty($errors)) {
            $this->session->set('old', $data);
            flash('error', 'Please correct the errors below');
            redirect('/register');
        }

        // Check if user already exists
        $db = service('database');
        $existingUser = $db->selectOne(
            "SELECT id FROM users WHERE username = ? OR email = ?",
            [$data['username'], $data['email']]
        );

        if ($existingUser) {
            $this->session->set('old', $data);
            flash('error', 'Username or email already exists');
            redirect('/register');
        }

        // Create user
        $passwordHash = hash_password($data['password']);
        $salt = bin2hex(random_bytes(32));

        $userId = $db->insert(
            "INSERT INTO users (username, email, password_hash, salt, role, created_at, updated_at)
             VALUES (?, ?, ?, ?, 'user', NOW(), NOW())",
            [$data['username'], $data['email'], $passwordHash, $salt]
        );

        if ($userId) {
            flash('success', 'Account created successfully. Please login.');
            redirect('/login');
        } else {
            flash('error', 'Failed to create account. Please try again.');
            redirect('/register');
        }
    }

    /**
     * Show forgot password form
     */
    public function showForgotPassword(): string
    {
        return $this->view->render('auth.forgot-password', [
            'title' => 'Forgot Password - BlackNet v2',
            'error' => get_flash('error'),
            'success' => get_flash('success')
        ]);
    }

    /**
     * Handle forgot password
     */
    public function forgotPassword(): void
    {
        $email = $_POST['email'] ?? '';

        if (empty($email)) {
            flash('error', 'Email is required');
            redirect('/forgot-password');
        }

        // In a real application, you would:
        // 1. Check if email exists
        // 2. Generate password reset token
        // 3. Send email with reset link
        // 4. Store token in database with expiration

        flash('success', 'If an account with that email exists, we have sent a password reset link.');
        redirect('/forgot-password');
    }
}