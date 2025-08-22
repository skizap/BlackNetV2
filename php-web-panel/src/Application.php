<?php
/**
 * BlackNet v2 - Main Application Class
 *
 * Handles application initialization, routing, and security
 */

namespace BlackNet;

use BlackNet\Security\CSRF;
use BlackNet\Security\RateLimiter;
use BlackNet\Database\Database;
use BlackNet\Session\SessionManager;
use BlackNet\Logging\Logger;
use BlackNet\Middleware\MiddlewareManager;
use BlackNet\Routing\Router;
use BlackNet\View\View;
use BlackNet\Auth\AuthManager;
use Exception;
use Throwable;

class Application
{
    /** @var Router */
    private Router $router;

    /** @var Database */
    private Database $database;

    /** @var SessionManager */
    private SessionManager $session;

    /** @var AuthManager */
    private AuthManager $auth;

    /** @var Logger */
    private Logger $logger;

    /** @var CSRF */
    private CSRF $csrf;

    /** @var RateLimiter */
    private RateLimiter $rateLimiter;

    /** @var MiddlewareManager */
    private MiddlewareManager $middleware;

    /** @var View */
    private View $view;

    /** @var array */
    private array $config;

    /**
     * Application constructor
     */
    public function __construct()
    {
        $this->initializeConfiguration();
        $this->initializeCoreComponents();
        $this->initializeSecurity();
        $this->initializeRoutes();
    }

    /**
     * Initialize application configuration
     */
    private function initializeConfiguration(): void
    {
        $this->config = [
            'app' => [
                'name' => getenv('APP_NAME') ?: 'BlackNet v2',
                'env' => getenv('APP_ENV') ?: 'production',
                'debug' => getenv('APP_DEBUG') === 'true',
                'url' => getenv('APP_URL') ?: 'http://localhost:8000',
                'key' => getenv('APP_KEY'),
                'timezone' => 'UTC'
            ],
            'database' => [
                'host' => getenv('DB_HOST'),
                'port' => getenv('DB_PORT') ?: 5432,
                'name' => getenv('DB_NAME'),
                'user' => getenv('DB_USER'),
                'pass' => getenv('DB_PASS'),
                'charset' => getenv('DB_CHARSET') ?: 'utf8'
            ],
            'session' => [
                'lifetime' => getenv('SESSION_LIFETIME') ?: 120,
                'secure' => getenv('SESSION_SECURE_COOKIE') === 'true',
                'http_only' => getenv('SESSION_HTTP_ONLY') === 'true',
                'same_site' => getenv('SESSION_SAME_SITE') ?: 'strict'
            ],
            'security' => [
                'csrf_token_length' => getenv('CSRF_TOKEN_LENGTH') ?: 32,
                'bcrypt_rounds' => getenv('BCRYPT_ROUNDS') ?: 12,
                'max_login_attempts' => getenv('MAX_LOGIN_ATTEMPTS') ?: 5,
                'lockout_time' => getenv('LOCKOUT_TIME') ?: 900,
                'rate_limit_requests' => getenv('RATE_LIMIT_REQUESTS') ?: 60,
                'rate_limit_window' => getenv('RATE_LIMIT_WINDOW') ?: 60
            ]
        ];
    }

    /**
     * Initialize core application components
     */
    private function initializeCoreComponents(): void
    {
        // Initialize logger first for error handling
        $this->logger = new Logger($this->config['app']);

        // Initialize database connection
        $this->database = new Database($this->config['database'], $this->logger);

        // Initialize session management
        $this->session = new SessionManager($this->config['session'], $this->logger);

        // Initialize view system
        $this->view = new View(__DIR__ . '/../views', __DIR__ . '/../templates');

        // Initialize authentication
        $this->auth = new AuthManager($this->database, $this->session, $this->logger, $this->config['security']);
    }

    /**
     * Initialize security components
     */
    private function initializeSecurity(): void
    {
        // Initialize CSRF protection
        $this->csrf = new CSRF($this->session, $this->config['security']);

        // Initialize rate limiting
        $this->rateLimiter = new RateLimiter($this->config['security'], $this->logger);

        // Initialize middleware manager
        $this->middleware = new MiddlewareManager();
    }

    /**
     * Initialize application routes
     */
    private function initializeRoutes(): void
    {
        $this->router = new Router($this->middleware);

        // Register middleware
        $this->middleware->register('auth', Middleware\AuthMiddleware::class);
        $this->middleware->register('csrf', Middleware\CSRFMiddleware::class);
        $this->middleware->register('api', Middleware\ApiMiddleware::class);
        $this->middleware->register('admin', Middleware\AuthMiddleware::class . ':admin');

        // Web routes
        $this->router->get('/', [Controllers\HomeController::class, 'index']);
        $this->router->get('/about', [Controllers\HomeController::class, 'about']);
        $this->router->get('/contact', [Controllers\HomeController::class, 'contact']);
        $this->router->post('/contact', [Controllers\HomeController::class, 'sendContact']);
        $this->router->get('/education', [Controllers\HomeController::class, 'education']);

        // Authentication routes
        $this->router->get('/login', [Controllers\AuthController::class, 'showLogin']);
        $this->router->post('/login', [Controllers\AuthController::class, 'login']);
        $this->router->get('/register', [Controllers\AuthController::class, 'showRegister']);
        $this->router->post('/register', [Controllers\AuthController::class, 'register']);
        $this->router->get('/forgot-password', [Controllers\AuthController::class, 'showForgotPassword']);
        $this->router->post('/forgot-password', [Controllers\AuthController::class, 'forgotPassword']);
        $this->router->get('/mfa', [Controllers\AuthController::class, 'showMFA']);
        $this->router->post('/mfa', [Controllers\AuthController::class, 'verifyMFA']);
        $this->router->post('/logout', [Controllers\AuthController::class, 'logout']);

        // Dashboard routes (protected)
        $this->router->get('/dashboard', [Controllers\DashboardController::class, 'index'])
                    ->middleware(['auth', 'csrf']);
        $this->router->get('/dashboard/profile', [Controllers\DashboardController::class, 'profile'])
                    ->middleware(['auth', 'csrf']);
        $this->router->post('/dashboard/profile', [Controllers\DashboardController::class, 'updateProfile'])
                    ->middleware(['auth', 'csrf']);
        $this->router->get('/dashboard/education', [Controllers\DashboardController::class, 'education'])
                    ->middleware(['auth', 'csrf']);
        $this->router->get('/dashboard/education/{topic}', [Controllers\DashboardController::class, 'showTopic'])
                    ->middleware(['auth', 'csrf']);

        // Educational routes
        $this->router->get('/education/{topic}', [Controllers\HomeController::class, 'showTopic']);

        // API routes
        $this->router->group('/api', function (Router $router) {
            $router->get('/system/stats', [Controllers\Api\SystemController::class, 'stats'])
                   ->middleware(['auth', 'api']);
            $router->get('/system/health', [Controllers\Api\SystemController::class, 'health'])
                   ->middleware(['auth', 'api']);
            $router->get('/education/modules', [Controllers\Api\EducationController::class, 'modules'])
                   ->middleware(['auth', 'api']);
            $router->post('/education/progress', [Controllers\Api\EducationController::class, 'progress'])
                   ->middleware(['auth', 'api', 'csrf']);
        });
    }

    /**
     * Run the application
     */
    public function run(): void
    {
        try {
            // Handle the request
            $method = $_SERVER['REQUEST_METHOD'];
            $uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

            // Apply global middleware
            $this->applyGlobalMiddleware();

            // Route the request
            $response = $this->router->dispatch($method, $uri);

            // Send response
            $this->sendResponse($response);

        } catch (Throwable $e) {
            $this->handleException($e);
        }
    }

    /**
     * Apply global middleware
     */
    private function applyGlobalMiddleware(): void
    {
        // Rate limiting
        $this->rateLimiter->checkLimit();

        // Security headers
        $this->setSecurityHeaders();

        // CSRF protection for state-changing requests
        if (in_array($_SERVER['REQUEST_METHOD'], ['POST', 'PUT', 'PATCH', 'DELETE'])) {
            $this->csrf->validateToken();
        }
    }

    /**
     * Set security headers
     */
    private function setSecurityHeaders(): void
    {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('X-XSS-Protection: 1; mode=block');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Content-Security-Policy: default-src \'self\'; script-src \'self\' \'unsafe-inline\'; style-src \'self\' \'unsafe-inline\'; img-src \'self\' data:; font-src \'self\';');
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains; preload');
        header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
    }

    /**
     * Send HTTP response
     */
    private function sendResponse(mixed $response): void
    {
        if (is_array($response)) {
            header('Content-Type: application/json');
            echo json_encode($response);
        } elseif (is_string($response)) {
            echo $response;
        } else {
            echo (string) $response;
        }
    }

    /**
     * Handle application exceptions
     */
    private function handleException(Throwable $e): void
    {
        $this->logger->error('Application Error', [
            'message' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'trace' => $e->getTraceAsString()
        ]);

        if ($this->config['app']['debug']) {
            $this->sendErrorResponse(500, 'Internal Server Error', $e->getMessage());
        } else {
            $this->sendErrorResponse(500, 'Internal Server Error');
        }
    }

    /**
     * Send error response
     */
    private function sendErrorResponse(int $code, string $message, string $details = ''): void
    {
        http_response_code($code);
        header('Content-Type: application/json');

        $error = ['error' => $message];
        if ($details && $this->config['app']['debug']) {
            $error['details'] = $details;
        }

        echo json_encode($error);
    }

    /**
     * Get application instance (singleton pattern)
     */
    public static function getInstance(): self
    {
        static $instance = null;
        if ($instance === null) {
            $instance = new self();
        }
        return $instance;
    }

    /**
     * Get configuration value
     */
    public function getConfig(string $key = null)
    {
        if ($key === null) {
            return $this->config;
        }

        $keys = explode('.', $key);
        $value = $this->config;

        foreach ($keys as $k) {
            if (!isset($value[$k])) {
                return null;
            }
            $value = $value[$k];
        }

        return $value;
    }

    /**
     * Get service instance
     */
    public function getService(string $service)
    {
        return match ($service) {
            'database' => $this->database,
            'session' => $this->session,
            'auth' => $this->auth,
            'logger' => $this->logger,
            'csrf' => $this->csrf,
            'view' => $this->view,
            'router' => $this->router,
            default => null
        };
    }
}