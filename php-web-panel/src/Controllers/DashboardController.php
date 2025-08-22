<?php
/**
 * BlackNet v2 - Dashboard Controller
 *
 * Handles authenticated user dashboard and main application features
 */

namespace BlackNet\Controllers;

use BlackNet\View\View;
use BlackNet\Database\Database;
use BlackNet\Auth\AuthManager;

class DashboardController
{
    /** @var View */
    private View $view;

    /** @var Database */
    private Database $database;

    /** @var AuthManager */
    private AuthManager $auth;

    /**
     * DashboardController constructor
     */
    public function __construct()
    {
        $this->view = service('view');
        $this->database = service('database');
        $this->auth = service('auth');
    }

    /**
     * Show dashboard
     */
    public function index(): string
    {
        $user = $this->auth->user();
        $stats = $this->getDashboardStats();
        $recentActivity = $this->getRecentActivity();
        $systemHealth = $this->getSystemHealth();

        return $this->view->render('dashboard.index', [
            'title' => 'Dashboard - BlackNet v2',
            'user' => $user,
            'stats' => $stats,
            'recent_activity' => $recentActivity,
            'system_health' => $systemHealth,
            'permissions' => $user->getPermissions(),
            'educational_mode' => config('app.educational_mode', true)
        ]);
    }

    /**
     * Show profile page
     */
    public function profile(): string
    {
        $user = $this->auth->user();

        return $this->view->render('dashboard.profile', [
            'title' => 'Profile - BlackNet v2',
            'user' => $user,
            'success' => get_flash('success'),
            'error' => get_flash('error')
        ]);
    }

    /**
     * Update profile
     */
    public function updateProfile(): void
    {
        $user = $this->auth->user();

        $data = [
            'email' => $_POST['email'] ?? '',
            'current_password' => $_POST['current_password'] ?? '',
            'new_password' => $_POST['new_password'] ?? '',
            'confirm_password' => $_POST['confirm_password'] ?? ''
        ];

        $errors = [];

        // Validate email
        if (!empty($data['email']) && !is_valid_email($data['email'])) {
            $errors['email'] = 'Please enter a valid email address';
        }

        // Check if email is already taken by another user
        if (!empty($data['email']) && $data['email'] !== $user->email) {
            $existingUser = $this->database->selectOne(
                "SELECT id FROM users WHERE email = ? AND id != ?",
                [$data['email'], $user->id]
            );

            if ($existingUser) {
                $errors['email'] = 'Email address is already in use';
            }
        }

        // Handle password change
        if (!empty($data['new_password'])) {
            if (empty($data['current_password'])) {
                $errors['current_password'] = 'Current password is required to change password';
            } elseif (!verify_password($data['current_password'], $user->password_hash)) {
                $errors['current_password'] = 'Current password is incorrect';
            }

            if (strlen($data['new_password']) < 8) {
                $errors['new_password'] = 'New password must be at least 8 characters';
            }

            if ($data['new_password'] !== $data['confirm_password']) {
                $errors['confirm_password'] = 'Passwords do not match';
            }
        }

        if (!empty($errors)) {
            flash('error', 'Please correct the errors below');
            redirect('/dashboard/profile');
        }

        // Update user data
        $updateData = [];
        $updateFields = [];

        if (!empty($data['email']) && $data['email'] !== $user->email) {
            $updateData[] = $data['email'];
            $updateFields[] = 'email = ?';
            $user->email = $data['email'];
        }

        if (!empty($data['new_password'])) {
            $newPasswordHash = hash_password($data['new_password']);
            $updateData[] = $newPasswordHash;
            $updateFields[] = 'password_hash = ?';
            $updateFields[] = 'password_changed_at = NOW()';
            $user->password_changed_at = new \DateTime();
        }

        if (!empty($updateFields)) {
            $updateData[] = $user->id;
            $query = "UPDATE users SET " . implode(', ', $updateFields) . ", updated_at = NOW() WHERE id = ?";
            $this->database->update($query, $updateData);

            flash('success', 'Profile updated successfully');
        } else {
            flash('success', 'No changes were made');
        }

        redirect('/dashboard/profile');
    }

    /**
     * Get dashboard statistics
     */
    private function getDashboardStats(): array
    {
        $user = $this->auth->user();

        try {
            $stats = [
                'my_commands' => 0,
                'active_clients' => 0,
                'pending_commands' => 0,
                'completed_commands' => 0
            ];

            if ($user->isAdmin()) {
                // Admin sees all stats
                $systemStats = $this->database->selectOne("SELECT * FROM system_health");
                $stats = array_merge($stats, $systemStats);
            } else {
                // Regular users see their own stats
                $userStats = $this->database->selectOne(
                    "SELECT
                        COUNT(*) as my_commands,
                        COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_commands,
                        COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed_commands
                     FROM commands WHERE user_id = ?",
                    [$user->id]
                );

                $stats = array_merge($stats, $userStats);
            }

            return $stats;

        } catch (\Exception $e) {
            logger()->error('Failed to get dashboard stats', [
                'user_id' => $user->id,
                'error' => $e->getMessage()
            ]);

            return [
                'my_commands' => 0,
                'active_clients' => 0,
                'pending_commands' => 0,
                'completed_commands' => 0
            ];
        }
    }

    /**
     * Get recent activity
     */
    private function getRecentActivity(): array
    {
        $user = $this->auth->user();

        try {
            if ($user->isAdmin()) {
                // Admin sees all recent activity
                return $this->database->select(
                    "SELECT action, resource_type, timestamp, user_id
                     FROM audit_logs
                     ORDER BY timestamp DESC
                     LIMIT 10"
                );
            } else {
                // Regular users see their own activity
                return $this->database->select(
                    "SELECT action, resource_type, timestamp, user_id
                     FROM audit_logs
                     WHERE user_id = ?
                     ORDER BY timestamp DESC
                     LIMIT 10",
                    [$user->id]
                );
            }

        } catch (\Exception $e) {
            logger()->error('Failed to get recent activity', [
                'user_id' => $user->id,
                'error' => $e->getMessage()
            ]);

            return [];
        }
    }

    /**
     * Get system health information
     */
    private function getSystemHealth(): array
    {
        try {
            return $this->database->selectOne("SELECT * FROM system_health") ?? [];
        } catch (\Exception $e) {
            logger()->error('Failed to get system health', [
                'error' => $e->getMessage()
            ]);

            return [];
        }
    }

    /**
     * Show educational content
     */
    public function education(): string
    {
        $user = $this->auth->user();
        $topics = $this->getEducationalTopics();

        return $this->view->render('dashboard.education', [
            'title' => 'Educational Resources - BlackNet v2',
            'user' => $user,
            'topics' => $topics,
            'educational_mode' => config('app.educational_mode', true)
        ]);
    }

    /**
     * Show specific educational topic
     */
    public function showTopic(string $topic): string
    {
        $user = $this->auth->user();
        $topicData = $this->getTopicData($topic);

        if (!$topicData) {
            return $this->view->render('errors.404', [
                'title' => 'Topic Not Found - BlackNet v2',
                'message' => 'The requested educational topic was not found.'
            ]);
        }

        return $this->view->render('dashboard.topic', [
            'title' => $topicData['title'] . ' - BlackNet v2',
            'user' => $user,
            'topic' => $topicData,
            'educational_mode' => config('app.educational_mode', true)
        ]);
    }

    /**
     * Get educational topics
     */
    private function getEducationalTopics(): array
    {
        return [
            [
                'slug' => 'cybersecurity-intro',
                'title' => 'Introduction to Cybersecurity',
                'description' => 'Learn the fundamentals of cybersecurity and threat landscape',
                'level' => 'Beginner',
                'duration' => '2 hours',
                'modules' => 5
            ],
            [
                'slug' => 'network-security',
                'title' => 'Network Security',
                'description' => 'Understanding network protocols and security measures',
                'level' => 'Intermediate',
                'duration' => '3 hours',
                'modules' => 7
            ],
            [
                'slug' => 'malware-analysis',
                'title' => 'Malware Analysis',
                'description' => 'Learn how to analyze and understand malicious software',
                'level' => 'Advanced',
                'duration' => '4 hours',
                'modules' => 8
            ],
            [
                'slug' => 'web-security',
                'title' => 'Web Application Security',
                'description' => 'Common web vulnerabilities and how to prevent them',
                'level' => 'Intermediate',
                'duration' => '3 hours',
                'modules' => 6
            ],
            [
                'slug' => 'cryptography',
                'title' => 'Cryptography Fundamentals',
                'description' => 'Understanding encryption and cryptographic principles',
                'level' => 'Intermediate',
                'duration' => '3 hours',
                'modules' => 6
            ],
            [
                'slug' => 'incident-response',
                'title' => 'Incident Response',
                'description' => 'Learn how to respond to security incidents effectively',
                'level' => 'Advanced',
                'duration' => '4 hours',
                'modules' => 7
            ]
        ];
    }

    /**
     * Get topic data
     */
    private function getTopicData(string $slug): ?array
    {
        $topics = $this->getEducationalTopics();

        foreach ($topics as $topic) {
            if ($topic['slug'] === $slug) {
                return $topic;
            }
        }

        return null;
    }
}