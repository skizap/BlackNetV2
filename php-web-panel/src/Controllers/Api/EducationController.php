<?php
/**
 * BlackNet v2 - Education API Controller
 *
 * Handles educational content and progress tracking
 */

namespace BlackNet\Controllers\Api;

use BlackNet\Database\Database;
use BlackNet\Logging\Logger;
use BlackNet\Auth\AuthManager;

class EducationController
{
    /** @var Database */
    private Database $database;

    /** @var Logger */
    private Logger $logger;

    /** @var AuthManager */
    private AuthManager $auth;

    /**
     * EducationController constructor
     */
    public function __construct()
    {
        $this->database = service('database');
        $this->logger = service('logger');
        $this->auth = service('auth');
    }

    /**
     * Get educational modules
     */
    public function modules(): array
    {
        $user = $this->auth->user();

        try {
            $modules = [
                [
                    'id' => 'cybersecurity-intro',
                    'title' => 'Introduction to Cybersecurity',
                    'description' => 'Learn the fundamentals of cybersecurity and threat landscape',
                    'level' => 'Beginner',
                    'duration' => '2 hours',
                    'modules_count' => 5,
                    'difficulty' => 1,
                    'tags' => ['fundamentals', 'threats', 'security']
                ],
                [
                    'id' => 'network-security',
                    'title' => 'Network Security',
                    'description' => 'Understanding network protocols and security measures',
                    'level' => 'Intermediate',
                    'duration' => '3 hours',
                    'modules_count' => 7,
                    'difficulty' => 2,
                    'tags' => ['networking', 'protocols', 'firewalls']
                ],
                [
                    'id' => 'malware-analysis',
                    'title' => 'Malware Analysis',
                    'description' => 'Learn how to analyze and understand malicious software',
                    'level' => 'Advanced',
                    'duration' => '4 hours',
                    'modules_count' => 8,
                    'difficulty' => 3,
                    'tags' => ['malware', 'analysis', 'reverse-engineering']
                ],
                [
                    'id' => 'web-security',
                    'title' => 'Web Application Security',
                    'description' => 'Common web vulnerabilities and how to prevent them',
                    'level' => 'Intermediate',
                    'duration' => '3 hours',
                    'modules_count' => 6,
                    'difficulty' => 2,
                    'tags' => ['web', 'vulnerabilities', 'owasp']
                ],
                [
                    'id' => 'cryptography',
                    'title' => 'Cryptography Fundamentals',
                    'description' => 'Understanding encryption and cryptographic principles',
                    'level' => 'Intermediate',
                    'duration' => '3 hours',
                    'modules_count' => 6,
                    'difficulty' => 2,
                    'tags' => ['encryption', 'cryptography', 'algorithms']
                ],
                [
                    'id' => 'incident-response',
                    'title' => 'Incident Response',
                    'description' => 'Learn how to respond to security incidents effectively',
                    'level' => 'Advanced',
                    'duration' => '4 hours',
                    'modules_count' => 7,
                    'difficulty' => 3,
                    'tags' => ['incident-response', 'forensics', 'recovery']
                ]
            ];

            // Get user progress for each module
            foreach ($modules as &$module) {
                $module['progress'] = $this->getUserProgress($user->id, $module['id']);
                $module['completed'] = $module['progress'] >= 100;
            }

            return [
                'success' => true,
                'data' => $modules
            ];

        } catch (\Exception $e) {
            $this->logger->error('Failed to get educational modules', [
                'user_id' => $user->id,
                'error' => $e->getMessage()
            ]);

            return [
                'success' => false,
                'error' => 'Failed to retrieve educational modules'
            ];
        }
    }

    /**
     * Update learning progress
     */
    public function progress(): array
    {
        $user = $this->auth->user();

        $moduleId = $_POST['module_id'] ?? '';
        $progress = (int)($_POST['progress'] ?? 0);

        // Validate input
        if (empty($moduleId) || $progress < 0 || $progress > 100) {
            return [
                'success' => false,
                'error' => 'Invalid module ID or progress value'
            ];
        }

        try {
            // Check if progress record exists
            $existing = $this->database->selectOne(
                "SELECT id FROM user_education_progress WHERE user_id = ? AND module_id = ?",
                [$user->id, $moduleId]
            );

            if ($existing) {
                // Update existing progress
                $this->database->update(
                    "UPDATE user_education_progress SET progress = ?, updated_at = NOW() WHERE user_id = ? AND module_id = ?",
                    [$progress, $user->id, $moduleId]
                );
            } else {
                // Create new progress record
                $this->database->insert(
                    "INSERT INTO user_education_progress (user_id, module_id, progress, created_at, updated_at) VALUES (?, ?, ?, NOW(), NOW())",
                    [$user->id, $moduleId, $progress]
                );
            }

            // Log progress update
            $this->logger->info('Education progress updated', [
                'user_id' => $user->id,
                'module_id' => $moduleId,
                'progress' => $progress
            ]);

            return [
                'success' => true,
                'message' => 'Progress updated successfully',
                'data' => [
                    'module_id' => $moduleId,
                    'progress' => $progress,
                    'completed' => $progress >= 100
                ]
            ];

        } catch (\Exception $e) {
            $this->logger->error('Failed to update education progress', [
                'user_id' => $user->id,
                'module_id' => $moduleId,
                'error' => $e->getMessage()
            ]);

            return [
                'success' => false,
                'error' => 'Failed to update progress'
            ];
        }
    }

    /**
     * Get user progress for a module
     */
    private function getUserProgress(int $userId, string $moduleId): int
    {
        try {
            $progress = $this->database->selectOne(
                "SELECT progress FROM user_education_progress WHERE user_id = ? AND module_id = ?",
                [$userId, $moduleId]
            );

            return $progress ? (int)$progress['progress'] : 0;
        } catch (\Exception $e) {
            $this->logger->error('Failed to get user progress', [
                'user_id' => $userId,
                'module_id' => $moduleId,
                'error' => $e->getMessage()
            ]);
            return 0;
        }
    }

    /**
     * Get user statistics
     */
    public function stats(): array
    {
        $user = $this->auth->user();

        try {
            $stats = $this->database->selectOne("
                SELECT
                    COUNT(*) as total_modules,
                    COUNT(CASE WHEN progress >= 100 THEN 1 END) as completed_modules,
                    AVG(progress) as average_progress,
                    SUM(progress) as total_progress
                FROM user_education_progress
                WHERE user_id = ?
            ", [$user->id]);

            return [
                'success' => true,
                'data' => [
                    'total_modules' => (int)($stats['total_modules'] ?? 0),
                    'completed_modules' => (int)($stats['completed_modules'] ?? 0),
                    'average_progress' => round((float)($stats['average_progress'] ?? 0), 2),
                    'total_progress' => (int)($stats['total_progress'] ?? 0)
                ]
            ];

        } catch (\Exception $e) {
            $this->logger->error('Failed to get education stats', [
                'user_id' => $user->id,
                'error' => $e->getMessage()
            ]);

            return [
                'success' => false,
                'error' => 'Failed to retrieve education statistics'
            ];
        }
    }
}