#!/usr/bin/env python3
"""
BlackNET v2 Database Monitoring and Maintenance
Automated scripts for database health monitoring, maintenance tasks, and performance optimization.
"""

import os
import sys
import json
import psycopg2
import psycopg2.extras
from datetime import datetime, timedelta
from typing import Dict, List, Optional
import logging
import argparse
import smtplib
from email.mime.text import MIMEText
from email.mime.multipart import MIMEMultipart

# Configure logging
logging.basicConfig(
    level=logging.INFO,
    format='%(asctime)s - %(name)s - %(levelname)s - %(message)s',
    handlers=[
        logging.FileHandler('database_maintenance.log'),
        logging.StreamHandler(sys.stdout)
    ]
)
logger = logging.getLogger(__name__)

class DatabaseMonitor:
    """Database monitoring and maintenance class"""

    def __init__(self, db_config: Dict):
        self.db_config = db_config
        self.alert_thresholds = {
            'connection_count': 80,  # percentage of max_connections
            'disk_usage': 85,        # percentage
            'old_audit_logs_days': 90,  # days to keep
            'slow_query_ms': 1000,   # milliseconds
            'large_table_mb': 1000   # megabytes
        }

    def get_connection(self):
        """Get database connection"""
        return psycopg2.connect(**self.db_config)

    def get_system_health(self) -> Dict:
        """Get overall system health metrics"""
        try:
            with self.get_connection() as conn:
                with conn.cursor(cursor_factory=psycopg2.extras.RealDictCursor) as cursor:

                    # Get basic system metrics
                    cursor.execute("""
                        SELECT
                            (SELECT COUNT(*) FROM users WHERE is_active = true) as total_users,
                            (SELECT COUNT(*) FROM clients WHERE status = 'online' AND last_seen_at > NOW() - INTERVAL '5 minutes') as active_clients,
                            (SELECT COUNT(*) FROM commands WHERE status = 'queued') as pending_commands,
                            (SELECT COUNT(*) FROM commands WHERE status = 'failed' AND created_at > NOW() - INTERVAL '24 hours') as failed_commands_24h,
                            (SELECT COUNT(*) FROM audit_logs WHERE timestamp > NOW() - INTERVAL '24 hours') as audit_logs_24h
                    """)
                    health_data = cursor.fetchone()

                    # Get database size information
                    cursor.execute("""
                        SELECT
                            pg_size_pretty(pg_database_size(current_database())) as db_size,
                            pg_database_size(current_database()) as db_size_bytes
                    """)
                    size_data = cursor.fetchone()

                    # Get connection information
                    cursor.execute("""
                        SELECT
                            (SELECT setting FROM pg_settings WHERE name = 'max_connections')::int as max_connections,
                            (SELECT count(*) FROM pg_stat_activity) as active_connections
                    """)
                    connection_data = cursor.fetchone()

                    # Get table sizes
                    cursor.execute("""
                        SELECT
                            schemaname,
                            tablename,
                            pg_size_pretty(pg_total_relation_size(schemaname||'.'||tablename)) as size,
                            pg_total_relation_size(schemaname||'.'||tablename) as size_bytes
                        FROM pg_tables
                        WHERE schemaname = 'public'
                        ORDER BY size_bytes DESC
                        LIMIT 10
                    """)
                    table_sizes = cursor.fetchall()

                    return {
                        'timestamp': datetime.now().isoformat(),
                        'health': dict(health_data),
                        'database_size': dict(size_data),
                        'connections': dict(connection_data),
                        'largest_tables': table_sizes,
                        'status': 'healthy'
                    }

        except Exception as e:
            logger.error(f"Failed to get system health: {e}")
            return {
                'timestamp': datetime.now().isoformat(),
                'error': str(e),
                'status': 'error'
            }

    def get_performance_metrics(self) -> Dict:
        """Get database performance metrics"""
        try:
            with self.get_connection() as conn:
                with conn.cursor(cursor_factory=psycopg2.extras.RealDictCursor) as cursor:

                    # Get slow queries (if pg_stat_statements is available)
                    try:
                        cursor.execute("""
                            SELECT
                                query,
                                calls,
                                total_time,
                                mean_time,
                                rows
                            FROM pg_stat_statements
                            WHERE mean_time > %s
                            ORDER BY mean_time DESC
                            LIMIT 10
                        """, (self.alert_thresholds['slow_query_ms'],))
                        slow_queries = cursor.fetchall()
                    except:
                        slow_queries = []

                    # Get index usage
                    cursor.execute("""
                        SELECT
                            schemaname,
                            tablename,
                            indexname,
                            idx_scan,
                            idx_tup_read,
                            idx_tup_fetch
                        FROM pg_stat_user_indexes
                        WHERE schemaname = 'public'
                        ORDER BY idx_scan DESC
                        LIMIT 10
                    """)
                    index_usage = cursor.fetchall()

                    # Get table bloat estimation
                    cursor.execute("""
                        SELECT
                            schemaname,
                            tablename,
                            n_tup_ins as inserts,
                            n_tup_upd as updates,
                            n_tup_del as deletes,
                            n_live_tup as live_tuples,
                            n_dead_tup as dead_tuples,
                            CASE WHEN n_live_tup > 0 THEN round((n_dead_tup::float / n_live_tup::float) * 100, 2) ELSE 0 END as bloat_ratio
                        FROM pg_stat_user_tables
                        WHERE schemaname = 'public'
                        ORDER BY bloat_ratio DESC
                        LIMIT 10
                    """)
                    table_bloat = cursor.fetchall()

                    return {
                        'timestamp': datetime.now().isoformat(),
                        'slow_queries': slow_queries,
                        'index_usage': index_usage,
                        'table_bloat': table_bloat
                    }

        except Exception as e:
            logger.error(f"Failed to get performance metrics: {e}")
            return {
                'timestamp': datetime.now().isoformat(),
                'error': str(e)
            }

    def cleanup_expired_sessions(self) -> int:
        """Clean up expired sessions"""
        try:
            with self.get_connection() as conn:
                with conn.cursor() as cursor:
                    cursor.execute("""
                        UPDATE sessions
                        SET revoked_at = NOW()
                        WHERE expires_at < NOW() AND revoked_at IS NULL
                    """)
                    deleted_count = cursor.rowcount

                    if deleted_count > 0:
                        logger.info(f"Cleaned up {deleted_count} expired sessions")

                    conn.commit()
                    return deleted_count

        except Exception as e:
            logger.error(f"Failed to cleanup expired sessions: {e}")
            return 0

    def cleanup_old_audit_logs(self, days_to_keep: int = None) -> int:
        """Clean up old audit logs"""
        if days_to_keep is None:
            days_to_keep = self.alert_thresholds['old_audit_logs_days']

        try:
            with self.get_connection() as conn:
                with conn.cursor() as cursor:
                    cutoff_date = datetime.now() - timedelta(days=days_to_keep)

                    cursor.execute("""
                        DELETE FROM audit_logs
                        WHERE timestamp < %s
                    """, (cutoff_date,))

                    deleted_count = cursor.rowcount

                    if deleted_count > 0:
                        logger.info(f"Cleaned up {deleted_count} old audit logs (older than {days_to_keep} days)")

                    conn.commit()
                    return deleted_count

        except Exception as e:
            logger.error(f"Failed to cleanup old audit logs: {e}")
            return 0

    def vacuum_analyze_tables(self) -> Dict:
        """Run VACUUM ANALYZE on tables that need it"""
        results = {}

        try:
            with self.get_connection() as conn:
                with conn.cursor() as cursor:
                    # Get tables with high bloat
                    cursor.execute("""
                        SELECT schemaname, tablename
                        FROM pg_stat_user_tables
                        WHERE schemaname = 'public'
                          AND n_dead_tup > n_live_tup * 0.2
                        ORDER BY n_dead_tup DESC
                        LIMIT 5
                    """)

                    tables_to_vacuum = cursor.fetchall()

                    for table in tables_to_vacuum:
                        table_name = f"{table['schemaname']}.{table['tablename']}"
                        try:
                            cursor.execute(f"VACUUM ANALYZE {table_name}")
                            results[table_name] = 'success'
                            logger.info(f"VACUUM ANALYZE completed for {table_name}")
                        except Exception as e:
                            results[table_name] = f'error: {e}'
                            logger.error(f"Failed to VACUUM ANALYZE {table_name}: {e}")

                    conn.commit()

        except Exception as e:
            logger.error(f"Failed to run VACUUM ANALYZE: {e}")

        return results

    def reindex_tables(self) -> Dict:
        """Reindex tables that need it"""
        results = {}

        try:
            with self.get_connection() as conn:
                with conn.cursor() as cursor:
                    # Get indexes that might need reindexing (simplified check)
                    cursor.execute("""
                        SELECT
                            schemaname,
                            tablename,
                            indexname
                        FROM pg_stat_user_indexes
                        WHERE schemaname = 'public'
                          AND idx_scan = 0
                          AND (pg_relation_size(indexrelid) > 100 * 1024 * 1024) -- > 100MB
                        LIMIT 5
                    """)

                    indexes_to_reindex = cursor.fetchall()

                    for index in indexes_to_reindex:
                        index_name = f"{index['schemaname']}.{index['indexname']}"
                        try:
                            cursor.execute(f"REINDEX INDEX CONCURRENTLY {index_name}")
                            results[index_name] = 'success'
                            logger.info(f"REINDEX completed for {index_name}")
                        except Exception as e:
                            results[index_name] = f'error: {e}'
                            logger.error(f"Failed to REINDEX {index_name}: {e}")

                    conn.commit()

        except Exception as e:
            logger.error(f"Failed to run REINDEX: {e}")

        return results

    def check_alerts(self) -> List[Dict]:
        """Check for alert conditions"""
        alerts = []

        try:
            health = self.get_system_health()

            # Check connection count
            if health.get('connections'):
                conn_data = health['connections']
                max_conn = conn_data.get('max_connections', 100)
                active_conn = conn_data.get('active_connections', 0)
                conn_percentage = (active_conn / max_conn) * 100

                if conn_percentage > self.alert_thresholds['connection_count']:
                    alerts.append({
                        'type': 'high_connection_count',
                        'severity': 'warning',
                        'message': f"High connection count: {active_conn}/{max_conn} ({conn_percentage:.1f}%)",
                        'data': conn_data
                    })

            # Check for failed commands
            if health.get('health'):
                failed_commands = health['health'].get('failed_commands_24h', 0)
                if failed_commands > 10:  # More than 10 failed commands in 24h
                    alerts.append({
                        'type': 'high_failure_rate',
                        'severity': 'error',
                        'message': f"High command failure rate: {failed_commands} failures in 24 hours",
                        'data': health['health']
                    })

        except Exception as e:
            logger.error(f"Failed to check alerts: {e}")
            alerts.append({
                'type': 'monitoring_error',
                'severity': 'error',
                'message': f"Failed to check alerts: {e}",
                'data': {}
            })

        return alerts

    def send_alert_email(self, alerts: List[Dict], recipients: List[str]):
        """Send alert email notification"""
        if not alerts:
            return

        try:
            msg = MIMEMultipart()
            msg['From'] = 'blacknet-monitoring@blacknet.local'
            msg['To'] = ', '.join(recipients)
            msg['Subject'] = f'BlackNET Database Alerts - {len(alerts)} issues detected'

            body = f"BlackNET Database Monitoring Alert\n\nGenerated: {datetime.now()}\n\n"
            body += f"Total alerts: {len(alerts)}\n\n"

            for i, alert in enumerate(alerts, 1):
                body += f"{i}. [{alert['severity'].upper()}] {alert['type']}\n"
                body += f"   {alert['message']}\n\n"

            msg.attach(MIMEText(body, 'plain'))

            # Note: In production, configure actual SMTP settings
            # with smtplib.SMTP('localhost') as server:
            #     server.send_message(msg)

            logger.info(f"Alert email would be sent to {recipients} with {len(alerts)} alerts")

        except Exception as e:
            logger.error(f"Failed to send alert email: {e}")

    def run_maintenance(self, full_maintenance: bool = False):
        """Run maintenance tasks"""
        logger.info("Starting database maintenance...")

        results = {
            'timestamp': datetime.now().isoformat(),
            'expired_sessions_cleaned': self.cleanup_expired_sessions(),
            'old_audit_logs_cleaned': self.cleanup_old_audit_logs(),
            'vacuum_results': {},
            'reindex_results': {}
        }

        if full_maintenance:
            logger.info("Running full maintenance...")
            results['vacuum_results'] = self.vacuum_analyze_tables()
            results['reindex_results'] = self.reindex_tables()

        # Check for alerts
        alerts = self.check_alerts()
        results['alerts'] = alerts

        if alerts:
            # Send alert notifications (configure recipients as needed)
            recipients = os.getenv('ALERT_EMAIL_RECIPIENTS', '').split(',')
            if recipients and recipients[0]:
                self.send_alert_email(alerts, recipients)

        logger.info("Database maintenance completed")
        return results

def main():
    """CLI interface for database monitoring and maintenance"""
    parser = argparse.ArgumentParser(description='BlackNET v2 Database Monitoring and Maintenance')
    parser.add_argument('--host', default='localhost', help='Database host')
    parser.add_argument('--port', type=int, default=5432, help='Database port')
    parser.add_argument('--database', default='blacknet', help='Database name')
    parser.add_argument('--user', default='blacknet', help='Database user')
    parser.add_argument('--password', help='Database password')

    subparsers = parser.add_subparsers(dest='command', help='Available commands')

    # Health check command
    subparsers.add_parser('health', help='Show system health')

    # Performance command
    subparsers.add_parser('performance', help='Show performance metrics')

    # Maintenance command
    maintenance_parser = subparsers.add_parser('maintenance', help='Run maintenance tasks')
    maintenance_parser.add_argument('--full', action='store_true', help='Run full maintenance')

    # Cleanup command
    cleanup_parser = subparsers.add_parser('cleanup', help='Run cleanup tasks')
    cleanup_parser.add_argument('--audit-days', type=int, help='Days to keep audit logs')

    # Alerts command
    subparsers.add_parser('alerts', help='Check for alerts')

    args = parser.parse_args()

    if not args.command:
        parser.print_help()
        return

    # Database configuration
    db_config = {
        'host': args.host,
        'port': args.port,
        'database': args.database,
        'user': args.user,
        'password': args.password or os.getenv('DB_PASSWORD', '')
    }

    monitor = DatabaseMonitor(db_config)

    try:
        if args.command == 'health':
            health = monitor.get_system_health()
            print(json.dumps(health, indent=2, default=str))

        elif args.command == 'performance':
            performance = monitor.get_performance_metrics()
            print(json.dumps(performance, indent=2, default=str))

        elif args.command == 'maintenance':
            results = monitor.run_maintenance(args.full)
            print(json.dumps(results, indent=2, default=str))

        elif args.command == 'cleanup':
            results = {
                'expired_sessions_cleaned': monitor.cleanup_expired_sessions(),
                'old_audit_logs_cleaned': monitor.cleanup_old_audit_logs(args.audit_days)
            }
            print(json.dumps(results, indent=2, default=str))

        elif args.command == 'alerts':
            alerts = monitor.check_alerts()
            print(json.dumps(alerts, indent=2, default=str))

    except Exception as e:
        logger.error(f"Command failed: {e}")
        sys.exit(1)

if __name__ == "__main__":
    main()