<?php
/**
 * BlackNet v2 - System API Controller
 *
 * Handles system-related API endpoints
 */

namespace BlackNet\Controllers\Api;

use BlackNet\Database\Database;
use BlackNet\Logging\Logger;

class SystemController
{
    /** @var Database */
    private Database $database;

    /** @var Logger */
    private Logger $logger;

    /**
     * SystemController constructor
     */
    public function __construct()
    {
        $this->database = service('database');
        $this->logger = service('logger');
    }

    /**
     * Get system statistics
     */
    public function stats(): array
    {
        try {
            $stats = $this->database->selectOne("SELECT * FROM system_health");

            return [
                'success' => true,
                'data' => [
                    'total_users' => $stats['total_users'] ?? 0,
                    'active_clients' => $stats['active_clients'] ?? 0,
                    'pending_commands' => $stats['pending_commands'] ?? 0,
                    'completed_commands' => $stats['completed_commands'] ?? 0,
                    'failed_commands_24h' => $stats['failed_commands_24h'] ?? 0,
                    'timestamp' => date('c')
                ]
            ];
        } catch (\Exception $e) {
            $this->logger->error('Failed to get system stats', [
                'error' => $e->getMessage()
            ]);

            return [
                'success' => false,
                'error' => 'Failed to retrieve system statistics'
            ];
        }
    }

    /**
     * Get system health
     */
    public function health(): array
    {
        try {
            // Check database connection
            $dbHealthy = $this->database->isConnected();

            // Check disk space
            $diskFree = disk_free_space('/');
            $diskTotal = disk_total_space('/');
            $diskUsage = $diskTotal > 0 ? (($diskTotal - $diskFree) / $diskTotal) * 100 : 0;

            // Check memory usage
            $memoryUsage = memory_get_usage(true);
            $memoryPeak = memory_get_peak_usage(true);

            // System load average
            $loadAverage = sys_getloadavg();

            $health = [
                'status' => 'healthy',
                'checks' => [
                    'database' => $dbHealthy ? 'healthy' : 'unhealthy',
                    'disk_space' => $diskUsage < 90 ? 'healthy' : 'warning',
                    'memory' => $memoryUsage < 134217728 ? 'healthy' : 'warning', // 128MB
                    'load_average' => $loadAverage[0] < 2.0 ? 'healthy' : 'warning'
                ],
                'metrics' => [
                    'disk_usage_percent' => round($diskUsage, 2),
                    'memory_usage_mb' => round($memoryUsage / 1024 / 1024, 2),
                    'memory_peak_mb' => round($memoryPeak / 1024 / 1024, 2),
                    'load_average_1min' => round($loadAverage[0], 2),
                    'load_average_5min' => round($loadAverage[1], 2),
                    'load_average_15min' => round($loadAverage[2], 2),
                    'uptime_seconds' => time() - (file_exists('/proc/uptime') ? explode(' ', file_get_contents('/proc/uptime'))[0] : 0)
                ],
                'timestamp' => date('c')
            ];

            // Determine overall status
            if (in_array('unhealthy', $health['checks'])) {
                $health['status'] = 'unhealthy';
            } elseif (in_array('warning', $health['checks'])) {
                $health['status'] = 'warning';
            }

            return [
                'success' => true,
                'data' => $health
            ];

        } catch (\Exception $e) {
            $this->logger->error('Failed to get system health', [
                'error' => $e->getMessage()
            ]);

            return [
                'success' => false,
                'error' => 'Failed to retrieve system health information'
            ];
        }
    }
}