<?php
/**
 * BlackNet v2 - Home Controller
 *
 * Handles public pages and educational content
 */

namespace BlackNet\Controllers;

use BlackNet\View\View;
use BlackNet\Database\Database;

class HomeController
{
    /** @var View */
    private View $view;

    /** @var Database */
    private Database $database;

    /**
     * HomeController constructor
     */
    public function __construct()
    {
        $this->view = service('view');
        $this->database = service('database');
    }

    /**
     * Show home page
     */
    public function index(): string
    {
        // Get system statistics for educational purposes
        $stats = $this->getSystemStats();

        return $this->view->render('home.index', [
            'title' => 'BlackNet v2 - Educational Cybersecurity Platform',
            'stats' => $stats,
            'educational_mode' => config('app.educational_mode', true),
            'features' => $this->getFeatures(),
            'is_authenticated' => authenticated()
        ]);
    }

    /**
     * Show about page
     */
    public function about(): string
    {
        return $this->view->render('home.about', [
            'title' => 'About - BlackNet v2',
            'educational_mode' => config('app.educational_mode', true)
        ]);
    }

    /**
     * Show education page
     */
    public function education(): string
    {
        $topics = $this->getEducationalTopics();

        return $this->view->render('home.education', [
            'title' => 'Educational Resources - BlackNet v2',
            'topics' => $topics,
            'educational_mode' => config('app.educational_mode', true)
        ]);
    }

    /**
     * Show contact page
     */
    public function contact(): string
    {
        return $this->view->render('home.contact', [
            'title' => 'Contact - BlackNet v2',
            'educational_mode' => config('app.educational_mode', true),
            'success' => get_flash('success'),
            'error' => get_flash('error')
        ]);
    }

    /**
     * Handle contact form
     */
    public function sendContact(): void
    {
        $data = [
            'name' => $_POST['name'] ?? '',
            'email' => $_POST['email'] ?? '',
            'subject' => $_POST['subject'] ?? '',
            'message' => $_POST['message'] ?? ''
        ];

        $errors = validate($data, [
            'name' => 'required|min:2|max:100',
            'email' => 'required|email',
            'subject' => 'required|min:5|max:200',
            'message' => 'required|min:10|max:2000'
        ]);

        if (!empty($errors)) {
            set_old($data);
            flash('error', 'Please correct the errors below');
            redirect('/contact');
        }

        // In a real application, you would send an email here
        // For now, we'll just log it
        logger()->info('Contact form submitted', [
            'name' => $data['name'],
            'email' => $data['email'],
            'subject' => $data['subject']
        ]);

        flash('success', 'Thank you for your message. We will get back to you soon.');
        redirect('/contact');
    }

    /**
     * Get system statistics
     */
    private function getSystemStats(): array
    {
        try {
            // Get basic system information
            $stats = $this->database->selectOne("SELECT * FROM system_health");

            return [
                'total_users' => $stats['total_users'] ?? 0,
                'active_clients' => $stats['active_clients'] ?? 0,
                'pending_commands' => $stats['pending_commands'] ?? 0,
                'failed_commands_24h' => $stats['failed_commands_24h'] ?? 0,
                'educational_mode' => config('app.educational_mode', true)
            ];
        } catch (\Exception $e) {
            logger()->error('Failed to get system stats', [
                'error' => $e->getMessage()
            ]);

            return [
                'total_users' => 0,
                'active_clients' => 0,
                'pending_commands' => 0,
                'failed_commands_24h' => 0,
                'educational_mode' => config('app.educational_mode', true)
            ];
        }
    }

    /**
     * Get platform features
     */
    private function getFeatures(): array
    {
        return [
            [
                'title' => 'Secure Authentication',
                'description' => 'Multi-factor authentication with secure password hashing',
                'icon' => 'shield'
            ],
            [
                'title' => 'Educational Mode',
                'description' => 'Comprehensive cybersecurity education and safe learning environment',
                'icon' => 'book'
            ],
            [
                'title' => 'Real-time Monitoring',
                'description' => 'Live system monitoring and security event tracking',
                'icon' => 'eye'
            ],
            [
                'title' => 'Command & Control',
                'description' => 'Secure command execution with comprehensive audit logging',
                'icon' => 'terminal'
            ],
            [
                'title' => 'Geographic Restrictions',
                'description' => 'Built-in geographic and resource usage limitations',
                'icon' => 'map'
            ],
            [
                'title' => 'API Integration',
                'description' => 'RESTful API with proper authentication and rate limiting',
                'icon' => 'code'
            ]
        ];
    }

    /**
     * Get educational topics
     */
    private function getEducationalTopics(): array
    {
        return [
            [
                'title' => 'Introduction to Cybersecurity',
                'description' => 'Learn the fundamentals of cybersecurity and threat landscape',
                'level' => 'Beginner',
                'duration' => '2 hours',
                'slug' => 'cybersecurity-intro'
            ],
            [
                'title' => 'Network Security',
                'description' => 'Understanding network protocols and security measures',
                'level' => 'Intermediate',
                'duration' => '3 hours',
                'slug' => 'network-security'
            ],
            [
                'title' => 'Malware Analysis',
                'description' => 'Learn how to analyze and understand malicious software',
                'level' => 'Advanced',
                'duration' => '4 hours',
                'slug' => 'malware-analysis'
            ],
            [
                'title' => 'Web Application Security',
                'description' => 'Common web vulnerabilities and how to prevent them',
                'level' => 'Intermediate',
                'duration' => '3 hours',
                'slug' => 'web-security'
            ],
            [
                'title' => 'Cryptography Fundamentals',
                'description' => 'Understanding encryption and cryptographic principles',
                'level' => 'Intermediate',
                'duration' => '3 hours',
                'slug' => 'cryptography'
            ],
            [
                'title' => 'Incident Response',
                'description' => 'Learn how to respond to security incidents effectively',
                'level' => 'Advanced',
                'duration' => '4 hours',
                'slug' => 'incident-response'
            ]
        ];
    }
}