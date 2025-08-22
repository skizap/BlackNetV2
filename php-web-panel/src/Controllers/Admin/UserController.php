<?php
/**
 * BlackNet v2 - Admin User Controller
 *
 * Handles user management for administrators
 */

namespace BlackNet\Controllers\Admin;

use BlackNet\Database\Database;
use BlackNet\Logging\Logger;
use BlackNet\Auth\AuthManager;
use BlackNet\View\View;

class UserController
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
     * UserController constructor
     */
    public function __construct()
    {
        $this->database = service('database');
        $this->logger = service('logger');
        $this->auth = service('auth');
        $this->view = service('view');
    }

    /**
     * Show user management dashboard
     */
    public function index(): string
    {
        $currentUser = $this->auth->user();

        // Get users with pagination
        $page = (int)($_GET['page'] ?? 1);
        $perPage = 20;
        $offset = ($page - 1) * $perPage;

        try {
            // Get total users count
            $totalUsers = $this->database->selectOne("SELECT COUNT(*) as count FROM users WHERE deleted_at IS NULL");
            $totalPages = ceil($totalUsers['count'] / $perPage);

            // Get users for current page
            $users = $this->database->select(
                "SELECT id, username, email, role, is_active, is_verified, last_login_at, created_at
                 FROM users
                 WHERE deleted_at IS NULL
                 ORDER BY created_at DESC
                 LIMIT ? OFFSET ?",
                [$perPage, $offset]
            );

            // Get user statistics
            $stats = $this->database->selectOne("
                SELECT
                    COUNT(*) as total_users,
                    COUNT(CASE WHEN is_active = true THEN 1 END) as active_users,
                    COUNT(CASE WHEN role = 'admin' THEN 1 END) as admin_users,
                    COUNT(CASE WHEN role = 'analyst' THEN 1 END) as analyst_users
                FROM users
                WHERE deleted_at IS NULL
            ");

            return $this->view->render('admin.users.index', [
                'title' => 'User Management - BlackNet v2',
                'users' => $users,
                'stats' => $stats,
                'currentPage' => $page,
                'totalPages' => $totalPages,
                'hasNextPage' => $page < $totalPages,
                'hasPrevPage' => $page > 1,
                'success' => get_flash('success'),
                'error' => get_flash('error')
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Failed to load user management', [
                'user_id' => $currentUser->id,
                'error' => $e->getMessage()
            ]);

            return $this->view->render('errors.500', [
                'title' => 'Error - BlackNet v2',
                'message' => 'Failed to load user management dashboard'
            ]);
        }
    }

    /**
     * Show create user form
     */
    public function create(): string
    {
        return $this->view->render('admin.users.create', [
            'title' => 'Create User - BlackNet v2',
            'old' => session()->get('old', []),
            'error' => get_flash('error')
        ]);
    }

    /**
     * Store new user
     */
    public function store(): void
    {
        $currentUser = $this->auth->user();

        $data = [
            'username' => $_POST['username'] ?? '',
            'email' => $_POST['email'] ?? '',
            'password' => $_POST['password'] ?? '',
            'role' => $_POST['role'] ?? 'user',
            'is_active' => isset($_POST['is_active']),
            'is_verified' => isset($_POST['is_verified'])
        ];

        $errors = validate($data, [
            'username' => 'required|username|min:3|max:50',
            'email' => 'required|email',
            'password' => 'required|password|min:8',
            'role' => 'required|in:admin,analyst,user'
        ]);

        if (!empty($errors)) {
            session()->set('old', $data);
            flash('error', 'Please correct the errors below');
            redirect('/admin/users/create');
        }

        // Check if user already exists
        $existingUser = $this->database->selectOne(
            "SELECT id FROM users WHERE username = ? OR email = ?",
            [$data['username'], $data['email']]
        );

        if ($existingUser) {
            session()->set('old', $data);
            flash('error', 'Username or email already exists');
            redirect('/admin/users/create');
        }

        try {
            // Create user
            $passwordHash = hash_password($data['password']);
            $salt = bin2hex(random_bytes(32));

            $userId = $this->database->insert(
                "INSERT INTO users (username, email, password_hash, salt, role, is_active, is_verified, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())",
                [
                    $data['username'],
                    $data['email'],
                    $passwordHash,
                    $salt,
                    $data['role'],
                    $data['is_active'],
                    $data['is_verified']
                ]
            );

            // Log user creation
            $this->logger->info('User created by admin', [
                'admin_id' => $currentUser->id,
                'admin_username' => $currentUser->username,
                'new_user_id' => $userId,
                'new_username' => $data['username'],
                'role' => $data['role']
            ]);

            flash('success', 'User created successfully');
            redirect('/admin/users');

        } catch (\Exception $e) {
            $this->logger->error('Failed to create user', [
                'admin_id' => $currentUser->id,
                'error' => $e->getMessage()
            ]);

            session()->set('old', $data);
            flash('error', 'Failed to create user. Please try again.');
            redirect('/admin/users/create');
        }
    }

    /**
     * Show edit user form
     */
    public function edit(string $id): string
    {
        try {
            $user = $this->database->selectOne(
                "SELECT * FROM users WHERE id = ? AND deleted_at IS NULL",
                [$id]
            );

            if (!$user) {
                return $this->view->render('errors.404', [
                    'title' => 'User Not Found - BlackNet v2',
                    'message' => 'The requested user was not found.'
                ]);
            }

            return $this->view->render('admin.users.edit', [
                'title' => 'Edit User - BlackNet v2',
                'user' => $user,
                'old' => session()->get('old', []),
                'error' => get_flash('error')
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Failed to load user edit form', [
                'user_id' => $id,
                'error' => $e->getMessage()
            ]);

            return $this->view->render('errors.500', [
                'title' => 'Error - BlackNet v2',
                'message' => 'Failed to load user edit form'
            ]);
        }
    }

    /**
     * Update user
     */
    public function update(string $id): void
    {
        $currentUser = $this->auth->user();

        // Prevent admin from deactivating themselves
        if ($id === $currentUser->id && !isset($_POST['is_active'])) {
            flash('error', 'You cannot deactivate your own account');
            redirect("/admin/users/{$id}/edit");
        }

        $data = [
            'email' => $_POST['email'] ?? '',
            'role' => $_POST['role'] ?? 'user',
            'is_active' => isset($_POST['is_active']),
            'is_verified' => isset($_POST['is_verified'])
        ];

        $errors = validate($data, [
            'email' => 'required|email',
            'role' => 'required|in:admin,analyst,user'
        ]);

        if (!empty($errors)) {
            session()->set('old', $data);
            flash('error', 'Please correct the errors below');
            redirect("/admin/users/{$id}/edit");
        }

        // Check if email is already taken by another user
        $existingUser = $this->database->selectOne(
            "SELECT id FROM users WHERE email = ? AND id != ?",
            [$data['email'], $id]
        );

        if ($existingUser) {
            session()->set('old', $data);
            flash('error', 'Email address is already in use');
            redirect("/admin/users/{$id}/edit");
        }

        try {
            // Update user
            $this->database->update(
                "UPDATE users SET email = ?, role = ?, is_active = ?, is_verified = ?, updated_at = NOW() WHERE id = ?",
                [$data['email'], $data['role'], $data['is_active'], $data['is_verified'], $id]
            );

            // Log user update
            $this->logger->info('User updated by admin', [
                'admin_id' => $currentUser->id,
                'admin_username' => $currentUser->username,
                'updated_user_id' => $id,
                'changes' => $data
            ]);

            flash('success', 'User updated successfully');
            redirect('/admin/users');

        } catch (\Exception $e) {
            $this->logger->error('Failed to update user', [
                'admin_id' => $currentUser->id,
                'user_id' => $id,
                'error' => $e->getMessage()
            ]);

            session()->set('old', $data);
            flash('error', 'Failed to update user. Please try again.');
            redirect("/admin/users/{$id}/edit");
        }
    }

    /**
     * Delete user (soft delete)
     */
    public function delete(string $id): void
    {
        $currentUser = $this->auth->user();

        // Prevent admin from deleting themselves
        if ($id === $currentUser->id) {
            flash('error', 'You cannot delete your own account');
            redirect('/admin/users');
        }

        try {
            // Soft delete user
            $this->database->update(
                "UPDATE users SET deleted_at = NOW() WHERE id = ?",
                [$id]
            );

            // Log user deletion
            $this->logger->info('User deleted by admin', [
                'admin_id' => $currentUser->id,
                'admin_username' => $currentUser->username,
                'deleted_user_id' => $id
            ]);

            flash('success', 'User deleted successfully');
            redirect('/admin/users');

        } catch (\Exception $e) {
            $this->logger->error('Failed to delete user', [
                'admin_id' => $currentUser->id,
                'user_id' => $id,
                'error' => $e->getMessage()
            ]);

            flash('error', 'Failed to delete user. Please try again.');
            redirect('/admin/users');
        }
    }

    /**
     * Reset user password
     */
    public function resetPassword(string $id): void
    {
        $currentUser = $this->auth->user();

        $newPassword = $_POST['new_password'] ?? '';

        if (empty($newPassword) || strlen($newPassword) < 8) {
            flash('error', 'Password must be at least 8 characters long');
            redirect("/admin/users/{$id}/edit");
        }

        try {
            // Update password
            $passwordHash = hash_password($newPassword);
            $salt = bin2hex(random_bytes(32));

            $this->database->update(
                "UPDATE users SET password_hash = ?, salt = ?, password_changed_at = NOW(), updated_at = NOW() WHERE id = ?",
                [$passwordHash, $salt, $id]
            );

            // Log password reset
            $this->logger->info('User password reset by admin', [
                'admin_id' => $currentUser->id,
                'admin_username' => $currentUser->username,
                'reset_user_id' => $id
            ]);

            flash('success', 'Password reset successfully');
            redirect('/admin/users');

        } catch (\Exception $e) {
            $this->logger->error('Failed to reset user password', [
                'admin_id' => $currentUser->id,
                'user_id' => $id,
                'error' => $e->getMessage()
            ]);

            flash('error', 'Failed to reset password. Please try again.');
            redirect("/admin/users/{$id}/edit");
        }
    }
}