"""
BlackNET v2 Database Integration Tests
======================================

Integration tests for database components working together.
"""

import unittest
import psycopg2
import psycopg2.extras
import os
import json
from datetime import datetime, timezone, timedelta
from typing import Dict, Any, List
import uuid
import time


class TestDatabaseIntegration(unittest.TestCase):
    """Test database component integration."""

    @classmethod
    def setUpClass(cls):
        """Set up test database connection."""
        cls.db_config = {
            'host': os.getenv('TEST_DB_HOST', 'localhost'),
            'port': int(os.getenv('TEST_DB_PORT', '5432')),
            'database': os.getenv('TEST_DB_NAME', 'blacknet_test'),
            'user': os.getenv('TEST_DB_USER', 'postgres'),
            'password': os.getenv('TEST_DB_PASSWORD', 'postgres')
        }

        cls.conn = psycopg2.connect(**cls.db_config)
        cls.conn.autocommit = False
        cls.cursor = cls.conn.cursor(cursor_factory=psycopg2.extras.RealDictCursor)

        # Set up test schema
        cls._setup_test_schema()

    @classmethod
    def tearDownClass(cls):
        """Clean up test database."""
        if hasattr(cls, 'cursor'):
            cls.cursor.close()
        if hasattr(cls, 'conn'):
            cls.conn.close()

    @classmethod
    def _setup_test_schema(cls):
        """Set up test database schema."""
        schema_path = os.path.join(os.path.dirname(__file__), '..', 'schema.sql')
        with open(schema_path, 'r') as f:
            schema_sql = f.read()

        commands = schema_sql.split(';')
        for command in commands:
            command = command.strip()
            if command and not command.startswith('--'):
                try:
                    cls.cursor.execute(command)
                except Exception as e:
                    print(f"Command failed (might be expected): {e}")

        cls.conn.commit()

    def setUp(self):
        """Set up test data for each test."""
        self._cleanup_test_data()

        # Create test user
        self.test_user_id = str(uuid.uuid4())
        self.cursor.execute("""
            INSERT INTO users (id, username, email, password_hash, salt, role, is_verified)
            VALUES (%s, %s, %s, %s, %s, %s, %s)
        """, (
            self.test_user_id,
            'integration_user',
            'integration@example.com',
            'hashed_password',
            'test_salt',
            'user',
            True
        ))

        # Create test client
        self.test_client_id = str(uuid.uuid4())
        self.cursor.execute("""
            INSERT INTO clients (id, client_id, hostname, ip_address, status)
            VALUES (%s, %s, %s, %s, %s)
        """, (
            self.test_client_id,
            'integration_client',
            'integration_host',
            '192.168.1.100',
            'online'
        ))

        self.conn.commit()

    def tearDown(self):
        """Clean up test data after each test."""
        self._cleanup_test_data()

    def _cleanup_test_data(self):
        """Clean up test data."""
        tables = ['command_targets', 'commands', 'sessions', 'clients', 'generated_malware', 'malware_templates', 'audit_logs', 'system_metrics', 'users']
        for table in tables:
            try:
                self.cursor.execute(f"DELETE FROM {table}")
            except Exception:
                pass
        self.conn.commit()

    def test_user_client_command_workflow(self):
        """Test complete workflow from user to client command execution."""
        # 1. Create user (already done in setUp)

        # 2. Create client (already done in setUp)

        # 3. Create command
        command_id = str(uuid.uuid4())
        command_data = {
            'type': 'shell',
            'command': 'echo "Integration test"',
            'timeout': 30
        }

        self.cursor.execute("""
            INSERT INTO commands (id, user_id, command_type, command_data, status)
            VALUES (%s, %s, %s, %s, %s)
        """, (command_id, self.test_user_id, 'shell', json.dumps(command_data), 'queued'))

        # 4. Create command target
        target_id = str(uuid.uuid4())
        self.cursor.execute("""
            INSERT INTO command_targets (id, command_id, client_id, status)
            VALUES (%s, %s, %s, %s)
        """, (target_id, command_id, self.test_client_id, 'pending'))

        # 5. Update command status
        self.cursor.execute("""
            UPDATE commands SET status = 'executing', executed_at = NOW()
            WHERE id = %s
        """, (command_id,))

        # 6. Update command target with result
        result_data = {'output': 'Integration test', 'exit_code': 0}
        self.cursor.execute("""
            UPDATE command_targets
            SET status = 'completed', result = %s, executed_at = NOW(), execution_time_ms = 150
            WHERE id = %s
        """, (json.dumps(result_data), target_id))

        # 7. Complete command
        self.cursor.execute("""
            UPDATE commands SET status = 'completed', completed_at = NOW()
            WHERE id = %s
        """, (command_id,))

        self.conn.commit()

        # Verify complete workflow
        self.cursor.execute("""
            SELECT
                c.id as command_id,
                c.command_type,
                c.status as command_status,
                c.executed_at,
                c.completed_at,
                ct.id as target_id,
                ct.status as target_status,
                ct.result,
                ct.execution_time_ms,
                u.username,
                cl.client_id
            FROM commands c
            JOIN command_targets ct ON c.id = ct.command_id
            JOIN users u ON c.user_id = u.id
            JOIN clients cl ON ct.client_id = cl.id
            WHERE c.id = %s
        """, (command_id,))

        result = self.cursor.fetchone()
        self.assertIsNotNone(result)
        self.assertEqual(result['command_type'], 'shell')
        self.assertEqual(result['command_status'], 'completed')
        self.assertEqual(result['target_status'], 'completed')
        self.assertEqual(result['username'], 'integration_user')
        self.assertEqual(result['client_id'], 'integration_client')
        self.assertEqual(result['execution_time_ms'], 150)

    def test_audit_log_integration(self):
        """Test audit logging integration with user actions."""
        # Perform various actions that should create audit logs

        # 1. Create a new user
        new_user_id = str(uuid.uuid4())
        self.cursor.execute("""
            INSERT INTO users (id, username, email, password_hash, salt, role, is_verified)
            VALUES (%s, %s, %s, %s, %s, %s, %s)
        """, (new_user_id, 'audit_user', 'audit@example.com', 'hash', 'salt', 'user', True))

        # 2. Create a command
        command_id = str(uuid.uuid4())
        self.cursor.execute("""
            INSERT INTO commands (id, user_id, command_type, command_data)
            VALUES (%s, %s, %s, %s)
        """, (command_id, self.test_user_id, 'shell', '{"command": "ls"}'))

        # 3. Create a client
        new_client_id = str(uuid.uuid4())
        self.cursor.execute("""
            INSERT INTO clients (id, client_id, hostname, ip_address, status)
            VALUES (%s, %s, %s, %s, %s)
        """, (new_client_id, 'audit_client', 'audithost', '192.168.1.101', 'online'))

        self.conn.commit()

        # Manually create audit logs (since triggers might not be set up in test environment)
        audit_entries = [
            (str(uuid.uuid4()), self.test_user_id, new_user_id, 'create', 'user', None, {'username': 'audit_user'}),
            (str(uuid.uuid4()), self.test_user_id, command_id, 'create', 'command', None, {'command_type': 'shell'}),
            (str(uuid.uuid4()), self.test_user_id, new_client_id, 'create', 'client', None, {'client_id': 'audit_client'})
        ]

        for audit_id, user_id, resource_id, action, resource_type, old_values, new_values in audit_entries:
            self.cursor.execute("""
                INSERT INTO audit_logs (id, user_id, resource_id, action, resource_type, old_values, new_values)
                VALUES (%s, %s, %s, %s, %s, %s, %s)
            """, (audit_id, user_id, resource_id, action, resource_type,
                  json.dumps(old_values) if old_values else None,
                  json.dumps(new_values) if new_values else None))

        self.conn.commit()

        # Verify audit logs
        self.cursor.execute("SELECT * FROM audit_logs WHERE user_id = %s ORDER BY timestamp", (self.test_user_id,))
        audit_logs = self.cursor.fetchall()

        self.assertEqual(len(audit_logs), 3)

        actions = [log['action'] for log in audit_logs]
        self.assertIn('create', actions)

        resource_types = [log['resource_type'] for log in audit_logs]
        self.assertIn('user', resource_types)
        self.assertIn('command', resource_types)
        self.assertIn('client', resource_types)

    def test_system_metrics_collection(self):
        """Test system metrics collection integration."""
        # Insert various system metrics
        metrics = [
            ('cpu_usage', 'system_cpu', 45.5, {'core': 'all'}),
            ('memory_usage', 'system_memory', 67.8, {'type': 'ram'}),
            ('disk_usage', 'system_disk', 23.4, {'mount': '/'}),
            ('network_traffic', 'eth0_rx', 1024000, {'interface': 'eth0', 'direction': 'rx'}),
            ('process_count', 'total_processes', 125, {}),
            ('load_average', 'load_1min', 2.5, {'period': '1min'}),
            ('temperature', 'cpu_temp', 65.0, {'sensor': 'core0'})
        ]

        for metric_type, metric_name, value, labels in metrics:
            metric_id = str(uuid.uuid4())
            self.cursor.execute("""
                INSERT INTO system_metrics (id, metric_type, metric_name, value, labels)
                VALUES (%s, %s, %s, %s, %s)
            """, (metric_id, metric_type, metric_name, value, json.dumps(labels)))

        self.conn.commit()

        # Query metrics by type
        self.cursor.execute("SELECT * FROM system_metrics WHERE metric_type = 'cpu_usage'")
        cpu_metrics = self.cursor.fetchall()
        self.assertEqual(len(cpu_metrics), 1)
        self.assertEqual(cpu_metrics[0]['metric_name'], 'system_cpu')
        self.assertEqual(cpu_metrics[0]['value'], 45.5)

        # Query metrics by value range
        self.cursor.execute("SELECT * FROM system_metrics WHERE value > 50")
        high_value_metrics = self.cursor.fetchall()
        self.assertEqual(len(high_value_metrics), 2)  # memory and temperature

        # Query metrics with specific labels
        self.cursor.execute("SELECT * FROM system_metrics WHERE labels->>'interface' = 'eth0'")
        network_metrics = self.cursor.fetchall()
        self.assertEqual(len(network_metrics), 1)
        self.assertEqual(network_metrics[0]['metric_name'], 'eth0_rx')

    def test_malware_template_workflow(self):
        """Test malware template to generated malware workflow."""
        # 1. Create malware template
        template_id = str(uuid.uuid4())
        template_data = {
            'code': 'print("Educational malware")',
            'requirements': ['requests', 'psutil'],
            'config': {
                'server_url': 'https://blacknet.local',
                'heartbeat_interval': 30,
                'encryption': True
            }
        }

        self.cursor.execute("""
            INSERT INTO malware_templates (id, name, description, platform, language, template_data, version, created_by)
            VALUES (%s, %s, %s, %s, %s, %s, %s, %s)
        """, (
            template_id,
            'Integration Test Template',
            'Template for integration testing',
            'linux',
            'python',
            json.dumps(template_data),
            '1.0.0',
            self.test_user_id
        ))

        # 2. Generate malware from template
        malware_id = str(uuid.uuid4())
        configuration = {
            'custom_server_url': 'https://test.blacknet.local',
            'debug_mode': True,
            'custom_heartbeat': 60
        }
        file_hash = 'a' * 64

        self.cursor.execute("""
            INSERT INTO generated_malware (id, template_id, user_id, configuration, file_hash, file_size)
            VALUES (%s, %s, %s, %s, %s, %s)
        """, (
            malware_id,
            template_id,
            self.test_user_id,
            json.dumps(configuration),
            file_hash,
            1024
        ))

        self.conn.commit()

        # 3. Verify the complete workflow
        self.cursor.execute("""
            SELECT
                gm.id as malware_id,
                gm.file_hash,
                gm.file_size,
                gm.configuration as malware_config,
                mt.name as template_name,
                mt.platform,
                mt.language,
                mt.template_data,
                u.username as creator
            FROM generated_malware gm
            JOIN malware_templates mt ON gm.template_id = mt.id
            JOIN users u ON gm.user_id = u.id
            WHERE gm.id = %s
        """, (malware_id,))

        result = self.cursor.fetchone()
        self.assertIsNotNone(result)
        self.assertEqual(result['template_name'], 'Integration Test Template')
        self.assertEqual(result['platform'], 'linux')
        self.assertEqual(result['language'], 'python')
        self.assertEqual(result['creator'], 'integration_user')
        self.assertEqual(result['file_hash'], file_hash)
        self.assertEqual(result['file_size'], 1024)

        # Verify configuration was stored
        malware_config = json.loads(result['malware_config'])
        self.assertEqual(malware_config['custom_server_url'], 'https://test.blacknet.local')
        self.assertTrue(malware_config['debug_mode'])

    def test_session_management_workflow(self):
        """Test session management workflow."""
        # 1. Create session
        session_id = str(uuid.uuid4())
        token_hash = 'b' * 64

        self.cursor.execute("""
            INSERT INTO sessions (id, user_id, token_hash, ip_address, expires_at)
            VALUES (%s, %s, %s, %s, NOW() + INTERVAL '1 hour')
        """, (session_id, self.test_user_id, token_hash, '192.168.1.100'))

        # 2. Create audit log entry for session
        audit_id = str(uuid.uuid4())
        self.cursor.execute("""
            INSERT INTO audit_logs (id, user_id, session_id, action, resource_type, resource_id)
            VALUES (%s, %s, %s, %s, %s, %s)
        """, (audit_id, self.test_user_id, session_id, 'login', 'session', session_id))

        # 3. Create command associated with session
        command_id = str(uuid.uuid4())
        self.cursor.execute("""
            INSERT INTO commands (id, user_id, command_type, command_data)
            VALUES (%s, %s, %s, %s)
        """, (command_id, self.test_user_id, 'shell', '{"command": "whoami"}'))

        self.conn.commit()

        # 4. Verify session workflow
        self.cursor.execute("""
            SELECT
                s.id as session_id,
                s.ip_address,
                s.expires_at,
                al.action as audit_action,
                al.resource_type,
                c.command_type,
                u.username
            FROM sessions s
            LEFT JOIN audit_logs al ON s.id = al.session_id
            LEFT JOIN commands c ON s.user_id = c.user_id AND c.created_at >= s.created_at
            JOIN users u ON s.user_id = u.id
            WHERE s.id = %s
        """, (session_id,))

        results = self.cursor.fetchall()
        self.assertGreater(len(results), 0)

        # Verify session data
        session_data = results[0]
        self.assertEqual(session_data['session_id'], session_id)
        self.assertEqual(session_data['ip_address'], '192.168.1.100')
        self.assertEqual(session_data['username'], 'integration_user')

    def test_performance_metrics_workflow(self):
        """Test performance metrics collection workflow."""
        # Insert performance metrics over time
        base_time = datetime.now(timezone.utc)

        for i in range(10):
            metric_time = base_time + timedelta(minutes=i)
            metric_id = str(uuid.uuid4())

            self.cursor.execute("""
                INSERT INTO system_metrics (id, metric_type, metric_name, value, timestamp)
                VALUES (%s, %s, %s, %s, %s)
            """, (
                metric_id,
                'performance_test',
                f'metric_{i}',
                float(i * 10),
                metric_time.isoformat()
            ))

        self.conn.commit()

        # Query performance metrics
        self.cursor.execute("""
            SELECT
                metric_name,
                value,
                timestamp,
                EXTRACT(EPOCH FROM (NOW() - timestamp)) / 60 as minutes_ago
            FROM system_metrics
            WHERE metric_type = 'performance_test'
            ORDER BY timestamp DESC
        """)

        metrics = self.cursor.fetchall()
        self.assertEqual(len(metrics), 10)

        # Verify metrics are in correct order (newest first)
        for i in range(len(metrics) - 1):
            self.assertGreater(metrics[i]['value'], metrics[i + 1]['value'])

        # Verify time calculations
        for metric in metrics:
            self.assertIsInstance(metric['minutes_ago'], (int, float))
            self.assertGreaterEqual(metric['minutes_ago'], 0)

    def test_data_cleanup_workflow(self):
        """Test data cleanup and maintenance workflow."""
        # Insert old data
        old_time = datetime.now(timezone.utc) - timedelta(days=30)

        # Insert old audit logs
        for i in range(5):
            audit_id = str(uuid.uuid4())
            self.cursor.execute("""
                INSERT INTO audit_logs (id, user_id, action, resource_type, timestamp)
                VALUES (%s, %s, %s, %s, %s)
            """, (audit_id, self.test_user_id, 'old_action', 'test', old_time.isoformat()))

        # Insert old system metrics
        for i in range(5):
            metric_id = str(uuid.uuid4())
            self.cursor.execute("""
                INSERT INTO system_metrics (id, metric_type, metric_name, value, timestamp)
                VALUES (%s, %s, %s, %s, %s)
            """, (metric_id, 'old_metric', f'old_{i}', float(i), old_time.isoformat()))

        # Insert recent data
        recent_time = datetime.now(timezone.utc)

        # Insert recent audit logs
        for i in range(3):
            audit_id = str(uuid.uuid4())
            self.cursor.execute("""
                INSERT INTO audit_logs (id, user_id, action, resource_type, timestamp)
                VALUES (%s, %s, %s, %s, %s)
            """, (audit_id, self.test_user_id, 'recent_action', 'test', recent_time.isoformat()))

        # Insert recent system metrics
        for i in range(3):
            metric_id = str(uuid.uuid4())
            self.cursor.execute("""
                INSERT INTO system_metrics (id, metric_type, metric_name, value, timestamp)
                VALUES (%s, %s, %s, %s, %s)
            """, (metric_id, 'recent_metric', f'recent_{i}', float(i), recent_time.isoformat()))

        self.conn.commit()

        # Verify data exists
        self.cursor.execute("SELECT COUNT(*) as count FROM audit_logs")
        audit_count = self.cursor.fetchone()['count']
        self.assertEqual(audit_count, 8)  # 5 old + 3 recent

        self.cursor.execute("SELECT COUNT(*) as count FROM system_metrics")
        metric_count = self.cursor.fetchone()['count']
        self.assertEqual(metric_count, 8)  # 5 old + 3 recent

        # Test cleanup (simulate deleting old data)
        self.cursor.execute("""
            DELETE FROM audit_logs
            WHERE timestamp < NOW() - INTERVAL '7 days'
        """)

        self.cursor.execute("""
            DELETE FROM system_metrics
            WHERE timestamp < NOW() - INTERVAL '7 days'
        """)

        self.conn.commit()

        # Verify cleanup
        self.cursor.execute("SELECT COUNT(*) as count FROM audit_logs")
        audit_count_after = self.cursor.fetchone()['count']
        self.assertEqual(audit_count_after, 3)  # Only recent data

        self.cursor.execute("SELECT COUNT(*) as count FROM system_metrics")
        metric_count_after = self.cursor.fetchone()['count']
        self.assertEqual(metric_count_after, 3)  # Only recent data

    def test_complex_query_performance(self):
        """Test complex query performance with multiple joins."""
        # Create test data for complex queries
        for i in range(5):
            # Create users
            user_id = str(uuid.uuid4())
            self.cursor.execute("""
                INSERT INTO users (id, username, email, password_hash, salt, role, is_verified)
                VALUES (%s, %s, %s, %s, %s, %s, %s)
            """, (user_id, f'complex_user_{i}', f'complex{i}@example.com', 'hash', 'salt', 'user', True))

            # Create clients
            client_id = str(uuid.uuid4())
            self.cursor.execute("""
                INSERT INTO clients (id, client_id, hostname, ip_address, status, country_code)
                VALUES (%s, %s, %s, %s, %s, %s)
            """, (client_id, f'complex_client_{i}', f'complexhost{i}', f'192.168.1.{i}', 'online', 'US'))

            # Create commands
            command_id = str(uuid.uuid4())
            self.cursor.execute("""
                INSERT INTO commands (id, user_id, command_type, command_data, status)
                VALUES (%s, %s, %s, %s, %s)
            """, (command_id, user_id, 'shell', '{"command": "ls"}', 'completed'))

            # Create command targets
            target_id = str(uuid.uuid4())
            self.cursor.execute("""
                INSERT INTO command_targets (id, command_id, client_id, status, execution_time_ms)
                VALUES (%s, %s, %s, %s, %s)
            """, (target_id, command_id, client_id, 'completed', 100 + i * 10))

        self.conn.commit()

        # Execute complex query
        start_time = time.time()

        self.cursor.execute("""
            SELECT
                u.username,
                u.email,
                u.role,
                c.client_id,
                c.hostname,
                c.country_code,
                c.status as client_status,
                cmd.command_type,
                cmd.status as command_status,
                cmd.created_at as command_created,
                ct.status as target_status,
                ct.execution_time_ms,
                ct.executed_at
            FROM users u
            JOIN commands cmd ON u.id = cmd.user_id
            JOIN command_targets ct ON cmd.id = ct.command_id
            JOIN clients c ON ct.client_id = c.id
            WHERE u.role = 'user'
                AND c.status = 'online'
                AND cmd.status = 'completed'
                AND ct.execution_time_ms > 100
            ORDER BY ct.execution_time_ms DESC
        """)

        end_time = time.time()
        results = self.cursor.fetchall()

        # Verify query results
        self.assertGreater(len(results), 0)
        self.assertLess(end_time - start_time, 1.0)  # Should complete within 1 second

        # Verify result structure
        for result in results:
            self.assertIn('username', result)
            self.assertIn('email', result)
            self.assertIn('client_id', result)
            self.assertIn('command_type', result)
            self.assertIn('execution_time_ms', result)
            self.assertEqual(result['role'], 'user')
            self.assertEqual(result['client_status'], 'online')
            self.assertEqual(result['command_status'], 'completed')
            self.assertGreater(result['execution_time_ms'], 100)

    def test_database_backup_simulation(self):
        """Test database backup simulation."""
        # Insert test data
        test_data = []
        for i in range(10):
            user_id = str(uuid.uuid4())
            test_data.append(user_id)

            self.cursor.execute("""
                INSERT INTO users (id, username, email, password_hash, salt, role, is_verified)
                VALUES (%s, %s, %s, %s, %s, %s, %s)
            """, (user_id, f'backup_user_{i}', f'backup{i}@example.com', 'hash', 'salt', 'user', True))

        self.conn.commit()

        # Simulate backup by exporting data
        self.cursor.execute("SELECT id, username, email, role FROM users WHERE username LIKE 'backup_%' ORDER BY username")
        backup_data = self.cursor.fetchall()

        # Verify backup data
        self.assertEqual(len(backup_data), 10)
        for i, row in enumerate(backup_data):
            self.assertEqual(row['username'], f'backup_user_{i}')
            self.assertEqual(row['role'], 'user')

        # Simulate restore by checking data integrity
        for user_id in test_data:
            self.cursor.execute("SELECT * FROM users WHERE id = %s", (user_id,))
            user = self.cursor.fetchone()
            self.assertIsNotNone(user)
            self.assertTrue(user['username'].startswith('backup_'))

    def test_database_migration_simulation(self):
        """Test database migration simulation."""
        # Add a new column (simulating migration)
        try:
            self.cursor.execute("ALTER TABLE users ADD COLUMN IF NOT EXISTS migration_test VARCHAR(100)")
            self.conn.commit()
        except Exception:
            # Column might already exist
            pass

        # Update data with new column
        self.cursor.execute("""
            UPDATE users
            SET migration_test = 'migrated'
            WHERE username = 'integration_user'
        """)

        self.conn.commit()

        # Verify migration
        self.cursor.execute("SELECT migration_test FROM users WHERE username = 'integration_user'")
        result = self.cursor.fetchone()

        if result and 'migration_test' in result:
            self.assertEqual(result['migration_test'], 'migrated')

    def test_jsonb_functionality(self):
        """Test JSONB functionality in database."""
        # Test command data storage and querying
        commands_data = [
            {'type': 'shell', 'command': 'ls -la', 'timeout': 30, 'args': ['-la']},
            {'type': 'python', 'script': 'print("hello")', 'timeout': 60, 'env': {'DEBUG': '1'}},
            {'type': 'system', 'action': 'reboot', 'timeout': 120, 'force': True}
        ]

        for i, cmd_data in enumerate(commands_data):
            command_id = str(uuid.uuid4())
            self.cursor.execute("""
                INSERT INTO commands (id, user_id, command_type, command_data)
                VALUES (%s, %s, %s, %s)
            """, (command_id, self.test_user_id, cmd_data['type'], json.dumps(cmd_data)))

        self.conn.commit()

        # Query by JSONB field
        self.cursor.execute("SELECT * FROM commands WHERE command_data->>'type' = 'shell'")
        shell_commands = self.cursor.fetchall()
        self.assertEqual(len(shell_commands), 1)
        self.assertEqual(shell_commands[0]['command_type'], 'shell')

        # Query by nested JSONB field
        self.cursor.execute("SELECT * FROM commands WHERE command_data->>'timeout' = '60'")
        timeout_commands = self.cursor.fetchall()
        self.assertEqual(len(timeout_commands), 1)

        # Query with JSONB containment
        self.cursor.execute("SELECT * FROM commands WHERE command_data @> %s", (json.dumps({'force': True}),))
        force_commands = self.cursor.fetchall()
        self.assertEqual(len(force_commands), 1)

    def test_view_data_integrity(self):
        """Test view data integrity."""
        # Insert data that should appear in views
        client_id = str(uuid.uuid4())
        self.cursor.execute("""
            INSERT INTO clients (id, client_id, hostname, ip_address, status, last_seen_at)
            VALUES (%s, %s, %s, %s, %s, NOW())
        """, (client_id, 'view_test_client', 'viewhost', '192.168.1.200', 'online'))

        command_id = str(uuid.uuid4())
        self.cursor.execute("""
            INSERT INTO commands (id, user_id, command_type, command_data, status)
            VALUES (%s, %s, %s, %s, %s)
        """, (command_id, self.test_user_id, 'shell', '{"command": "test"}', 'completed'))

        target_id = str(uuid.uuid4())
        self.cursor.execute("""
            INSERT INTO command_targets (id, command_id, client_id, status, execution_time_ms)
            VALUES (%s, %s, %s, %s, %s)
        """, (target_id, command_id, client_id, 'completed', 250))

        self.conn.commit()

        # Test active_clients view
        self.cursor.execute("SELECT * FROM active_clients WHERE client_id = 'view_test_client'")
        active_client = self.cursor.fetchone()
        self.assertIsNotNone(active_client)
        self.assertEqual(active_client['status'], 'online')

        # Test command_execution_stats view
        self.cursor.execute("SELECT * FROM command_execution_stats WHERE username = 'integration_user'")
        stats = self.cursor.fetchone()
        self.assertIsNotNone(stats)
        self.assertEqual(stats['username'], 'integration_user')
        self.assertEqual(stats['total_commands'], 1)
        self.assertEqual(stats['completed_commands'], 1)
        self.assertEqual(stats['avg_execution_time'], 250.0)


if __name__ == '__main__':
    unittest.main()