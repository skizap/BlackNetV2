"""
BlackNET v2 Database Schema Tests
==================================

Comprehensive tests for database schema, functions, views, and constraints.
"""

import unittest
import psycopg2
import psycopg2.extras
import os
import tempfile
import json
from datetime import datetime, timezone
from typing import Dict, Any, List
import uuid


class TestDatabaseSchema(unittest.TestCase):
    """Test database schema structure and constraints."""

    @classmethod
    def setUpClass(cls):
        """Set up test database connection."""
        # Use environment variables or defaults for test database
        cls.db_config = {
            'host': os.getenv('TEST_DB_HOST', 'localhost'),
            'port': int(os.getenv('TEST_DB_PORT', '5432')),
            'database': os.getenv('TEST_DB_NAME', 'blacknet_test'),
            'user': os.getenv('TEST_DB_USER', 'postgres'),
            'password': os.getenv('TEST_DB_PASSWORD', 'postgres')
        }

        # Create test database connection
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
        # Read and execute schema file
        schema_path = os.path.join(os.path.dirname(__file__), '..', 'schema.sql')
        with open(schema_path, 'r') as f:
            schema_sql = f.read()

        # Split SQL commands and execute them
        commands = schema_sql.split(';')
        for command in commands:
            command = command.strip()
            if command and not command.startswith('--'):
                try:
                    cls.cursor.execute(command)
                except Exception as e:
                    # Some commands might fail if already exist, that's okay
                    print(f"Command failed (might be expected): {e}")

        cls.conn.commit()

    def setUp(self):
        """Set up test data for each test."""
        # Clean up test data
        self._cleanup_test_data()

        # Insert test user
        self.test_user_id = str(uuid.uuid4())
        self.cursor.execute("""
            INSERT INTO users (id, username, email, password_hash, salt, role, is_verified)
            VALUES (%s, %s, %s, %s, %s, %s, %s)
        """, (
            self.test_user_id,
            'testuser',
            'test@example.com',
            'hashed_password',
            'test_salt',
            'user',
            True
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

    def test_users_table_creation(self):
        """Test users table was created with correct structure."""
        self.cursor.execute("""
            SELECT column_name, data_type, is_nullable, column_default
            FROM information_schema.columns
            WHERE table_name = 'users'
            ORDER BY ordinal_position
        """)
        columns = self.cursor.fetchall()

        expected_columns = [
            'id', 'username', 'email', 'password_hash', 'salt', 'role',
            'is_active', 'is_verified', 'mfa_secret', 'mfa_enabled',
            'last_login_at', 'failed_login_attempts', 'locked_until',
            'password_changed_at', 'created_at', 'updated_at', 'deleted_at'
        ]

        actual_columns = [col['column_name'] for col in columns]
        self.assertEqual(set(expected_columns), set(actual_columns))

        # Check primary key
        self.cursor.execute("""
            SELECT constraint_name
            FROM information_schema.table_constraints
            WHERE table_name = 'users' AND constraint_type = 'PRIMARY KEY'
        """)
        pk = self.cursor.fetchone()
        self.assertIsNotNone(pk)

    def test_users_table_constraints(self):
        """Test users table constraints."""
        # Test unique constraints
        with self.assertRaises(psycopg2.IntegrityError):
            self.cursor.execute("""
                INSERT INTO users (id, username, email, password_hash, salt, role)
                VALUES (%s, %s, %s, %s, %s, %s)
            """, (str(uuid.uuid4()), 'testuser', 'different@example.com', 'hash', 'salt', 'user'))
            self.conn.commit()

        self.conn.rollback()

        # Test role check constraint
        with self.assertRaises(psycopg2.IntegrityError):
            self.cursor.execute("""
                INSERT INTO users (id, username, email, password_hash, salt, role)
                VALUES (%s, %s, %s, %s, %s, %s)
            """, (str(uuid.uuid4()), 'user2', 'user2@example.com', 'hash', 'salt', 'invalid_role'))
            self.conn.commit()

        self.conn.rollback()

    def test_clients_table_creation(self):
        """Test clients table was created with correct structure."""
        self.cursor.execute("""
            SELECT column_name, data_type, is_nullable
            FROM information_schema.columns
            WHERE table_name = 'clients'
            ORDER BY ordinal_position
        """)
        columns = self.cursor.fetchall()

        expected_columns = [
            'id', 'client_id', 'hostname', 'ip_address', 'mac_address',
            'operating_system', 'os_version', 'architecture', 'country_code',
            'region', 'city', 'latitude', 'longitude', 'status', 'last_seen_at',
            'first_seen_at', 'created_at', 'updated_at', 'deleted_at'
        ]

        actual_columns = [col['column_name'] for col in columns]
        self.assertEqual(set(expected_columns), set(actual_columns))

    def test_commands_table_creation(self):
        """Test commands table was created with correct structure."""
        self.cursor.execute("""
            SELECT column_name, data_type, is_nullable
            FROM information_schema.columns
            WHERE table_name = 'commands'
            ORDER BY ordinal_position
        """)
        columns = self.cursor.fetchall()

        expected_columns = [
            'id', 'user_id', 'command_type', 'command_data', 'status',
            'priority', 'scheduled_at', 'executed_at', 'completed_at',
            'created_at', 'updated_at'
        ]

        actual_columns = [col['column_name'] for col in columns]
        self.assertEqual(set(expected_columns), set(actual_columns))

    def test_foreign_key_constraints(self):
        """Test foreign key constraints."""
        # Test commands -> users foreign key
        with self.assertRaises(psycopg2.IntegrityError):
            self.cursor.execute("""
                INSERT INTO commands (id, user_id, command_type, command_data)
                VALUES (%s, %s, %s, %s)
            """, (str(uuid.uuid4()), str(uuid.uuid4()), 'test', '{}'))
            self.conn.commit()

        self.conn.rollback()

    def test_indexes_creation(self):
        """Test that indexes were created."""
        # Check users table indexes
        self.cursor.execute("""
            SELECT indexname
            FROM pg_indexes
            WHERE tablename = 'users'
        """)
        user_indexes = [idx['indexname'] for idx in self.cursor.fetchall()]

        expected_user_indexes = [
            'idx_users_username',
            'idx_users_email',
            'idx_users_role',
            'idx_users_active',
            'idx_users_created_at'
        ]

        for expected_index in expected_user_indexes:
            self.assertIn(expected_index, user_indexes)

    def test_row_level_security(self):
        """Test that RLS is enabled on tables."""
        tables_with_rls = ['users', 'clients', 'commands', 'command_targets', 'generated_malware', 'audit_logs']

        for table in tables_with_rls:
            self.cursor.execute("""
                SELECT tablename
                FROM pg_tables t
                JOIN pg_class c ON t.tablename = c.relname
                WHERE t.tablename = %s AND c.relrowsecurity = true
            """, (table,))
            result = self.cursor.fetchone()
            self.assertIsNotNone(result, f"RLS not enabled on {table}")

    def test_partitioned_tables(self):
        """Test partitioned tables."""
        # Check audit_logs partitioning
        self.cursor.execute("""
            SELECT inhrelid::regclass
            FROM pg_inherits
            WHERE inhparent = 'audit_logs'::regclass
        """)
        audit_partitions = self.cursor.fetchall()
        self.assertGreater(len(audit_partitions), 0, "audit_logs should have partitions")

        # Check system_metrics partitioning
        self.cursor.execute("""
            SELECT inhrelid::regclass
            FROM pg_inherits
            WHERE inhparent = 'system_metrics'::regclass
        """)
        metrics_partitions = self.cursor.fetchall()
        self.assertGreater(len(metrics_partitions), 0, "system_metrics should have partitions")

    def test_views_creation(self):
        """Test that views were created."""
        views = ['active_clients', 'command_execution_stats', 'system_health']

        for view in views:
            self.cursor.execute("""
                SELECT table_name
                FROM information_schema.views
                WHERE table_name = %s
            """, (view,))
            result = self.cursor.fetchone()
            self.assertIsNotNone(result, f"View {view} not found")

    def test_active_clients_view(self):
        """Test active_clients view functionality."""
        # Insert test client
        client_id = str(uuid.uuid4())
        self.cursor.execute("""
            INSERT INTO clients (id, client_id, hostname, ip_address, status, last_seen_at)
            VALUES (%s, %s, %s, %s, %s, NOW())
        """, (client_id, 'test_client', 'testhost', '192.168.1.100', 'online'))

        self.conn.commit()

        # Query active_clients view
        self.cursor.execute("SELECT * FROM active_clients WHERE client_id = %s", ('test_client',))
        result = self.cursor.fetchone()

        self.assertIsNotNone(result)
        self.assertEqual(result['client_id'], 'test_client')
        self.assertEqual(result['status'], 'online')

    def test_system_health_view(self):
        """Test system_health view functionality."""
        self.cursor.execute("SELECT * FROM system_health ORDER BY metric")
        results = self.cursor.fetchall()

        # Should have at least some metrics
        self.assertGreater(len(results), 0)

        # Check for expected metrics
        metrics = [row['metric'] for row in results]
        expected_metrics = ['total_users', 'active_clients', 'pending_commands', 'failed_commands_24h']

        for expected_metric in expected_metrics:
            self.assertIn(expected_metric, metrics)

    def test_audit_functions(self):
        """Test audit logging functions."""
        # Test current_user_id function
        self.cursor.execute("SELECT current_user_id()")
        result = self.cursor.fetchone()
        # Should return NULL in test environment
        self.assertIsNone(result['current_user_id'])

        # Test log_audit_event function
        self.cursor.execute("""
            SELECT log_audit_event('test_action', 'test_resource', %s::UUID)
        """, (self.test_user_id,))

        # Check if audit log was created
        self.cursor.execute("SELECT * FROM audit_logs WHERE action = %s", ('test_action',))
        audit_log = self.cursor.fetchone()
        self.assertIsNotNone(audit_log)
        self.assertEqual(audit_log['action'], 'test_action')

    def test_user_data_insertion(self):
        """Test inserting valid user data."""
        user_id = str(uuid.uuid4())
        self.cursor.execute("""
            INSERT INTO users (id, username, email, password_hash, salt, role, is_verified)
            VALUES (%s, %s, %s, %s, %s, %s, %s)
        """, (user_id, 'newuser', 'newuser@example.com', 'hash', 'salt', 'user', True))

        self.conn.commit()

        # Verify insertion
        self.cursor.execute("SELECT * FROM users WHERE id = %s", (user_id,))
        user = self.cursor.fetchone()
        self.assertIsNotNone(user)
        self.assertEqual(user['username'], 'newuser')
        self.assertEqual(user['email'], 'newuser@example.com')

    def test_client_data_insertion(self):
        """Test inserting valid client data."""
        client_uuid = str(uuid.uuid4())
        self.cursor.execute("""
            INSERT INTO clients (id, client_id, hostname, ip_address, status)
            VALUES (%s, %s, %s, %s, %s)
        """, (client_uuid, 'test_client_123', 'testhost', '192.168.1.101', 'online'))

        self.conn.commit()

        # Verify insertion
        self.cursor.execute("SELECT * FROM clients WHERE id = %s", (client_uuid,))
        client = self.cursor.fetchone()
        self.assertIsNotNone(client)
        self.assertEqual(client['client_id'], 'test_client_123')
        self.assertEqual(client['status'], 'online')

    def test_command_data_insertion(self):
        """Test inserting valid command data."""
        command_id = str(uuid.uuid4())
        command_data = {'type': 'shell', 'command': 'echo "test"'}

        self.cursor.execute("""
            INSERT INTO commands (id, user_id, command_type, command_data)
            VALUES (%s, %s, %s, %s)
        """, (command_id, self.test_user_id, 'shell', json.dumps(command_data)))

        self.conn.commit()

        # Verify insertion
        self.cursor.execute("SELECT * FROM commands WHERE id = %s", (command_id,))
        command = self.cursor.fetchone()
        self.assertIsNotNone(command)
        self.assertEqual(command['command_type'], 'shell')
        self.assertEqual(command['user_id'], self.test_user_id)

    def test_command_targets_relationship(self):
        """Test command targets relationship."""
        # Insert command
        command_id = str(uuid.uuid4())
        self.cursor.execute("""
            INSERT INTO commands (id, user_id, command_type, command_data)
            VALUES (%s, %s, %s, %s)
        """, (command_id, self.test_user_id, 'shell', '{}'))

        # Insert client
        client_id = str(uuid.uuid4())
        self.cursor.execute("""
            INSERT INTO clients (id, client_id, hostname, ip_address, status)
            VALUES (%s, %s, %s, %s, %s)
        """, (client_id, 'target_client', 'targethost', '192.168.1.102', 'online'))

        # Insert command target
        target_id = str(uuid.uuid4())
        self.cursor.execute("""
            INSERT INTO command_targets (id, command_id, client_id)
            VALUES (%s, %s, %s)
        """, (target_id, command_id, client_id))

        self.conn.commit()

        # Verify relationship
        self.cursor.execute("""
            SELECT ct.*, c.command_type, cl.client_id
            FROM command_targets ct
            JOIN commands c ON ct.command_id = c.id
            JOIN clients cl ON ct.client_id = cl.id
            WHERE ct.id = %s
        """, (target_id,))

        result = self.cursor.fetchone()
        self.assertIsNotNone(result)
        self.assertEqual(result['command_type'], 'shell')
        self.assertEqual(result['client_id'], 'target_client')

    def test_malware_templates_insertion(self):
        """Test malware templates insertion."""
        template_id = str(uuid.uuid4())
        template_data = {
            'code': 'print("Educational malware template")',
            'requirements': ['requests'],
            'config': {'server_url': 'https://example.com'}
        }

        self.cursor.execute("""
            INSERT INTO malware_templates (id, name, description, platform, language, template_data, version, created_by)
            VALUES (%s, %s, %s, %s, %s, %s, %s, %s)
        """, (template_id, 'Test Template', 'Test description', 'linux', 'python',
              json.dumps(template_data), '1.0.0', self.test_user_id))

        self.conn.commit()

        # Verify insertion
        self.cursor.execute("SELECT * FROM malware_templates WHERE id = %s", (template_id,))
        template = self.cursor.fetchone()
        self.assertIsNotNone(template)
        self.assertEqual(template['name'], 'Test Template')
        self.assertEqual(template['platform'], 'linux')
        self.assertEqual(template['language'], 'python')

    def test_generated_malware_insertion(self):
        """Test generated malware insertion."""
        # Insert template first
        template_id = str(uuid.uuid4())
        self.cursor.execute("""
            INSERT INTO malware_templates (id, name, platform, language, template_data, version, created_by)
            VALUES (%s, %s, %s, %s, %s, %s, %s)
        """, (template_id, 'Test Template', 'linux', 'python', '{}', '1.0.0', self.test_user_id))

        # Insert generated malware
        malware_id = str(uuid.uuid4())
        configuration = {'custom_setting': 'value'}
        file_hash = 'a' * 64  # 64 character hash

        self.cursor.execute("""
            INSERT INTO generated_malware (id, template_id, user_id, configuration, file_hash)
            VALUES (%s, %s, %s, %s, %s)
        """, (malware_id, template_id, self.test_user_id, json.dumps(configuration), file_hash))

        self.conn.commit()

        # Verify insertion
        self.cursor.execute("SELECT * FROM generated_malware WHERE id = %s", (malware_id,))
        malware = self.cursor.fetchone()
        self.assertIsNotNone(malware)
        self.assertEqual(malware['file_hash'], file_hash)
        self.assertEqual(malware['template_id'], template_id)

    def test_sessions_insertion(self):
        """Test sessions insertion."""
        session_id = str(uuid.uuid4())
        token_hash = 'a' * 64

        self.cursor.execute("""
            INSERT INTO sessions (id, user_id, token_hash, ip_address, expires_at)
            VALUES (%s, %s, %s, %s, NOW() + INTERVAL '1 hour')
        """, (session_id, self.test_user_id, token_hash, '192.168.1.100'))

        self.conn.commit()

        # Verify insertion
        self.cursor.execute("SELECT * FROM sessions WHERE id = %s", (session_id,))
        session = self.cursor.fetchone()
        self.assertIsNotNone(session)
        self.assertEqual(session['token_hash'], token_hash)
        self.assertEqual(session['user_id'], self.test_user_id)

    def test_audit_logs_partitioning(self):
        """Test audit logs partitioning."""
        # Insert audit log
        audit_id = str(uuid.uuid4())
        self.cursor.execute("""
            INSERT INTO audit_logs (id, user_id, action, resource_type, timestamp)
            VALUES (%s, %s, %s, %s, NOW())
        """, (audit_id, self.test_user_id, 'test_action', 'test_resource'))

        self.conn.commit()

        # Verify insertion
        self.cursor.execute("SELECT * FROM audit_logs WHERE id = %s", (audit_id,))
        audit_log = self.cursor.fetchone()
        self.assertIsNotNone(audit_log)
        self.assertEqual(audit_log['action'], 'test_action')

    def test_system_metrics_partitioning(self):
        """Test system metrics partitioning."""
        # Insert system metric
        metric_id = str(uuid.uuid4())
        self.cursor.execute("""
            INSERT INTO system_metrics (id, metric_type, metric_name, value, timestamp)
            VALUES (%s, %s, %s, %s, NOW())
        """, (metric_id, 'test_metric', 'test_name', 123.45))

        self.conn.commit()

        # Verify insertion
        self.cursor.execute("SELECT * FROM system_metrics WHERE id = %s", (metric_id,))
        metric = self.cursor.fetchone()
        self.assertIsNotNone(metric)
        self.assertEqual(metric['metric_type'], 'test_metric')
        self.assertEqual(metric['value'], 123.45)

    def test_data_types_and_constraints(self):
        """Test data types and constraints."""
        # Test UUID generation
        user_id = str(uuid.uuid4())
        self.assertEqual(len(user_id), 36)  # UUID format

        # Test JSONB data type
        command_data = {'type': 'shell', 'command': 'ls -la', 'timeout': 30}
        command_id = str(uuid.uuid4())

        self.cursor.execute("""
            INSERT INTO commands (id, user_id, command_type, command_data)
            VALUES (%s, %s, %s, %s)
        """, (command_id, self.test_user_id, 'shell', json.dumps(command_data)))

        self.conn.commit()

        # Verify JSONB storage and retrieval
        self.cursor.execute("SELECT command_data FROM commands WHERE id = %s", (command_id,))
        result = self.cursor.fetchone()
        retrieved_data = json.loads(result['command_data'])
        self.assertEqual(retrieved_data, command_data)

    def test_cascade_deletes(self):
        """Test cascade delete functionality."""
        # Insert command
        command_id = str(uuid.uuid4())
        self.cursor.execute("""
            INSERT INTO commands (id, user_id, command_type, command_data)
            VALUES (%s, %s, %s, %s)
        """, (command_id, self.test_user_id, 'shell', '{}'))

        # Insert command target
        target_id = str(uuid.uuid4())
        client_id = str(uuid.uuid4())
        self.cursor.execute("""
            INSERT INTO clients (id, client_id, hostname, ip_address, status)
            VALUES (%s, %s, %s, %s, %s)
        """, (client_id, 'cascade_client', 'cascadehost', '192.168.1.103', 'online'))

        self.cursor.execute("""
            INSERT INTO command_targets (id, command_id, client_id)
            VALUES (%s, %s, %s)
        """, (target_id, command_id, client_id))

        self.conn.commit()

        # Delete command (should cascade to command_targets)
        self.cursor.execute("DELETE FROM commands WHERE id = %s", (command_id,))
        self.conn.commit()

        # Verify cascade delete
        self.cursor.execute("SELECT * FROM command_targets WHERE command_id = %s", (command_id,))
        result = self.cursor.fetchone()
        self.assertIsNone(result)

    def test_updated_at_trigger(self):
        """Test updated_at trigger functionality."""
        user_id = str(uuid.uuid4())
        self.cursor.execute("""
            INSERT INTO users (id, username, email, password_hash, salt, role, is_verified)
            VALUES (%s, %s, %s, %s, %s, %s, %s)
        """, (user_id, 'triggeruser', 'trigger@example.com', 'hash', 'salt', 'user', True))

        self.conn.commit()

        # Get initial updated_at
        self.cursor.execute("SELECT updated_at FROM users WHERE id = %s", (user_id,))
        initial_updated_at = self.cursor.fetchone()['updated_at']

        # Wait a moment and update
        import time
        time.sleep(0.1)

        self.cursor.execute("UPDATE users SET username = %s WHERE id = %s", ('updateduser', user_id))
        self.conn.commit()

        # Get updated updated_at
        self.cursor.execute("SELECT updated_at FROM users WHERE id = %s", (user_id,))
        final_updated_at = self.cursor.fetchone()['updated_at']

        # Should be different
        self.assertNotEqual(initial_updated_at, final_updated_at)

    def test_database_functions(self):
        """Test custom database functions."""
        # Test table existence check
        self.cursor.execute("SELECT EXISTS (SELECT 1 FROM information_schema.tables WHERE table_name = 'users')")
        result = self.cursor.fetchone()
        self.assertTrue(result['exists'])

        # Test current timestamp
        self.cursor.execute("SELECT NOW()")
        timestamp = self.cursor.fetchone()['now']
        self.assertIsNotNone(timestamp)

    def test_performance_indexes(self):
        """Test that performance indexes are working."""
        # Insert multiple users for testing
        for i in range(10):
            user_id = str(uuid.uuid4())
            self.cursor.execute("""
                INSERT INTO users (id, username, email, password_hash, salt, role, is_verified)
                VALUES (%s, %s, %s, %s, %s, %s, %s)
            """, (user_id, f'perfuser{i}', f'perf{i}@example.com', 'hash', 'salt', 'user', True))

        self.conn.commit()

        # Test indexed query performance (should use index)
        self.cursor.execute("EXPLAIN (ANALYZE, BUFFERS) SELECT * FROM users WHERE username = 'perfuser5'")
        explain_result = self.cursor.fetchall()

        # Check if index is being used
        explain_text = '\n'.join([row['QUERY PLAN'] for row in explain_result])
        self.assertIn('Index', explain_text)

    def test_security_constraints(self):
        """Test security-related constraints."""
        # Test email format constraint
        with self.assertRaises(psycopg2.IntegrityError):
            self.cursor.execute("""
                INSERT INTO users (id, username, email, password_hash, salt, role)
                VALUES (%s, %s, %s, %s, %s, %s)
            """, (str(uuid.uuid4()), 'baduser', 'invalid-email', 'hash', 'salt', 'user'))
            self.conn.commit()

        self.conn.rollback()

        # Test valid email
        user_id = str(uuid.uuid4())
        self.cursor.execute("""
            INSERT INTO users (id, username, email, password_hash, salt, role)
            VALUES (%s, %s, %s, %s, %s, %s)
        """, (user_id, 'gooduser', 'valid@example.com', 'hash', 'salt', 'user'))
        self.conn.commit()

        # Verify insertion
        self.cursor.execute("SELECT * FROM users WHERE id = %s", (user_id,))
        user = self.cursor.fetchone()
        self.assertIsNotNone(user)
        self.assertEqual(user['email'], 'valid@example.com')


if __name__ == '__main__':
    unittest.main()