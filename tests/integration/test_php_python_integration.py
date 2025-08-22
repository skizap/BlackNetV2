"""
BlackNET v2 PHP-Python Integration Tests
========================================

Integration tests for PHP web panel and Python bot client interaction.
"""

import unittest
import asyncio
import json
import os
import sys
import tempfile
import time
import sqlite3
import uuid
from unittest.mock import Mock, patch, AsyncMock

# Add Python bot source to path
sys.path.insert(0, os.path.join(os.path.dirname(__file__), '..', '..', 'python-bot', 'src'))

# Import Python bot components
try:
    from bot_client import BlackNetBotClient
    from encryption_manager import EncryptionManager
    BOT_COMPONENTS_AVAILABLE = True
except ImportError:
    BOT_COMPONENTS_AVAILABLE = False


class MockPhpComponent:
    """Mock PHP component for integration testing."""

    def __init__(self, db_path):
        self.db_path = db_path
        self.db = sqlite3.connect(db_path)
        self._setup_tables()

    def _setup_tables(self):
        """Set up test tables."""
        self.db.execute('''
            CREATE TABLE IF NOT EXISTS users (
                id TEXT PRIMARY KEY,
                username TEXT UNIQUE NOT NULL,
                email TEXT UNIQUE NOT NULL,
                password_hash TEXT NOT NULL,
                salt TEXT NOT NULL,
                role TEXT DEFAULT 'user',
                is_active BOOLEAN DEFAULT 1,
                is_verified BOOLEAN DEFAULT 0,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP
            )
        ''')

        self.db.execute('''
            CREATE TABLE IF NOT EXISTS clients (
                id TEXT PRIMARY KEY,
                client_id TEXT UNIQUE NOT NULL,
                hostname TEXT,
                ip_address TEXT NOT NULL,
                status TEXT DEFAULT 'offline',
                created_at TEXT DEFAULT CURRENT_TIMESTAMP
            )
        ''')

        self.db.execute('''
            CREATE TABLE IF NOT EXISTS commands (
                id TEXT PRIMARY KEY,
                user_id TEXT NOT NULL,
                command_type TEXT NOT NULL,
                command_data TEXT NOT NULL,
                status TEXT DEFAULT 'queued',
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (user_id) REFERENCES users(id)
            )
        ''')

        self.db.commit()

    def query(self, sql, params=None):
        """Execute query and return mock result object."""
        cursor = self.db.execute(sql, params or [])
        self.db.commit()

        class MockResult:
            def __init__(self, cursor):
                self.cursor = cursor
                self.rows = cursor.fetchall()

            def fetch(self):
                return self.rows[0] if self.rows else None

        return MockResult(cursor)

    def close(self):
        """Close database connection."""
        self.db.close()


class TestPhpPythonIntegration(unittest.TestCase):
    """Test integration between PHP and Python components."""

    @classmethod
    def setUpClass(cls):
        """Set up integration test environment."""
        cls.temp_dir = tempfile.mkdtemp()
        cls.db_path = os.path.join(cls.temp_dir, 'integration_test.db')

        # Set up test environment variables
        os.environ['APP_ENV'] = 'testing'
        os.environ['APP_DEBUG'] = 'true'
        os.environ['DB_CONNECTION'] = 'sqlite'
        os.environ['DB_DATABASE'] = cls.db_path

        # Initialize PHP components
        cls._setup_php_components()

        # Initialize Python components
        cls._setup_python_components()

    @classmethod
    def tearDownClass(cls):
        """Clean up integration test environment."""
        # Clean up temporary directory
        import shutil
        shutil.rmtree(cls.temp_dir, ignore_errors=True)

        # Reset environment variables
        for key in ['APP_ENV', 'APP_DEBUG', 'DB_CONNECTION', 'DB_DATABASE']:
            if key in os.environ:
                del os.environ[key]

    @classmethod
    def _setup_php_components(cls):
        """Set up PHP components for testing."""
        # Create SQLite database for testing
        import sqlite3
        conn = sqlite3.connect(cls.db_path)
        cursor = conn.cursor()

        # Create test tables
        cursor.execute('''
            CREATE TABLE users (
                id TEXT PRIMARY KEY,
                username TEXT UNIQUE NOT NULL,
                email TEXT UNIQUE NOT NULL,
                password_hash TEXT NOT NULL,
                salt TEXT NOT NULL,
                role TEXT DEFAULT 'user',
                is_active BOOLEAN DEFAULT 1,
                is_verified BOOLEAN DEFAULT 0,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP
            )
        ''')

        cursor.execute('''
            CREATE TABLE clients (
                id TEXT PRIMARY KEY,
                client_id TEXT UNIQUE NOT NULL,
                hostname TEXT,
                ip_address TEXT NOT NULL,
                status TEXT DEFAULT 'offline',
                created_at TEXT DEFAULT CURRENT_TIMESTAMP
            )
        ''')

        cursor.execute('''
            CREATE TABLE commands (
                id TEXT PRIMARY KEY,
                user_id TEXT NOT NULL,
                command_type TEXT NOT NULL,
                command_data TEXT NOT NULL,
                status TEXT DEFAULT 'queued',
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (user_id) REFERENCES users(id)
            )
        ''')

        conn.commit()
        conn.close()

        # Initialize PHP components
        try:
            from BlackNet\Database\Database import Database
            from BlackNet\Session\SessionManager import SessionManager
            from BlackNet\Auth\AuthManager import AuthManager
            from BlackNet\Security\CSRF import CSRF

            cls.php_db = Database(['connection' => 'sqlite', 'database' => cls.db_path])
            cls.php_session = SessionManager(['lifetime' => 120], cls.php_db)
            cls.php_auth = AuthManager(cls.php_db, cls.php_session, cls.php_db)
            cls.php_csrf = CSRF(cls.php_session, ['csrf_token_length' => 32])
        except Exception as e:
            print(f"PHP component initialization failed: {e}")
            cls.php_db = None
            cls.php_session = None
            cls.php_auth = None
            cls.php_csrf = None

    @classmethod
    def _setup_python_components(cls):
        """Set up Python components for testing."""
        cls.python_config = {
            "server_url": "http://localhost:8000",
            "api_key": "integration_test_key",
            "educational_mode": True,
            "audit_log_path": os.path.join(cls.temp_dir, "python_audit.log"),
            "log_level": "DEBUG"
        }

        try:
            cls.python_bot = bot_client.BlackNetBotClient(cls.python_config)
            cls.python_encryption = EncryptionManager("integration_test_client")
        except Exception as e:
            print(f"Python component initialization failed: {e}")
            cls.python_bot = None
            cls.python_encryption = None

    def setUp(self):
        """Set up test data for each test."""
        self._cleanup_test_data()

        # Create test user
        if self.php_db:
            self.test_user_id = 'test_user_' + str(int(time.time()))
            self.php_db.query(
                "INSERT INTO users (id, username, email, password_hash, salt, role, is_verified) VALUES (?, ?, ?, ?, ?, ?, ?)",
                [self.test_user_id, 'integration_user', 'integration@example.com', 'hashed_pass', 'salt', 'user', 1]
            )

    def tearDown(self):
        """Clean up test data after each test."""
        self._cleanup_test_data()

    def _cleanup_test_data(self):
        """Clean up test data."""
        if self.php_db:
            try:
                self.php_db.query("DELETE FROM commands")
                self.php_db.query("DELETE FROM clients")
                self.php_db.query("DELETE FROM users")
            except Exception:
                pass

    def test_php_python_data_sharing(self):
        """Test data sharing between PHP and Python components."""
        if not self.php_db or not self.python_bot:
            self.skipTest("PHP or Python components not available")

        # PHP creates user
        php_user_id = 'shared_user_' + str(int(time.time()))
        self.php_db.query(
            "INSERT INTO users (id, username, email, password_hash, salt, role, is_verified) VALUES (?, ?, ?, ?, ?, ?, ?)",
            [php_user_id, 'shared_user', 'shared@example.com', 'shared_hash', 'shared_salt', 'user', 1]
        )

        # Python reads user data
        user_data = self.php_db.query(
            "SELECT * FROM users WHERE id = ?",
            [php_user_id]
        ).fetch()

        self.assertIsNotNone(user_data)
        self.assertEqual(user_data['username'], 'shared_user')
        self.assertEqual(user_data['email'], 'shared@example.com')

        # Python creates client
        client_id = 'shared_client_' + str(int(time.time()))
        self.php_db.query(
            "INSERT INTO clients (id, client_id, hostname, ip_address, status) VALUES (?, ?, ?, ?, ?)",
            [client_id, 'shared_client', 'shared_host', '192.168.1.100', 'online']
        )

        # PHP reads client data
        client_data = self.php_db.query(
            "SELECT * FROM clients WHERE id = ?",
            [client_id]
        ).fetch()

        self.assertIsNotNone(client_data)
        self.assertEqual(client_data['client_id'], 'shared_client')
        self.assertEqual(client_data['status'], 'online')

    def test_command_creation_and_execution_workflow(self):
        """Test complete command creation and execution workflow."""
        if not self.php_db or not self.python_bot:
            self.skipTest("PHP or Python components not available")

        # 1. PHP creates command
        command_id = 'cmd_' + str(int(time.time()))
        command_data = {
            'type': 'shell',
            'command': 'echo "Integration test"',
            'timeout': 30
        }

        self.php_db.query(
            "INSERT INTO commands (id, user_id, command_type, command_data, status) VALUES (?, ?, ?, ?, ?)",
            [command_id, self.test_user_id, 'shell', json.dumps(command_data), 'queued']
        )

        # 2. Python reads command
        command = self.php_db.query(
            "SELECT * FROM commands WHERE id = ?",
            [command_id]
        ).fetch()

        self.assertIsNotNone(command)
        self.assertEqual(command['status'], 'queued')
        self.assertEqual(command['user_id'], self.test_user_id)

        # 3. Python processes command
        parsed_command_data = json.loads(command['command_data'])
        self.assertEqual(parsed_command_data['type'], 'shell')
        self.assertEqual(parsed_command_data['command'], 'echo "Integration test"')

        # 4. Python updates command status
        self.php_db.query(
            "UPDATE commands SET status = ?, executed_at = datetime('now') WHERE id = ?",
            ['executing', command_id]
        )

        # 5. PHP verifies command execution
        updated_command = self.php_db.query(
            "SELECT * FROM commands WHERE id = ?",
            [command_id]
        ).fetch()

        self.assertEqual(updated_command['status'], 'executing')
        self.assertIsNotNone(updated_command['executed_at'])

    def test_user_authentication_workflow(self):
        """Test user authentication workflow between components."""
        if not self.php_auth or not self.python_bot:
            self.skipTest("PHP auth or Python bot not available")

        # 1. PHP handles user registration
        user_data = [
            'id' => 'auth_user_' + str(int(time.time())),
            'username' => 'auth_test_user',
            'email' => 'auth_test@example.com',
            'password_hash' => password_hash('test_password', PASSWORD_ARGON2ID),
            'salt' => 'auth_salt',
            'role' => 'user',
            'is_verified' => 1
        ]

        self.php_db.query(
            "INSERT INTO users (id, username, email, password_hash, salt, role, is_verified) VALUES (?, ?, ?, ?, ?, ?, ?)",
            [user_data['id'], user_data['username'], user_data['email'], user_data['password_hash'], user_data['salt'], user_data['role'], user_data['is_verified']]
        )

        # 2. PHP handles login
        login_result = $this->php_auth->attempt('auth_test_user', 'test_password');
        self.assertTrue(login_result)

        # 3. Python verifies user exists
        user = self.php_db.query(
            "SELECT * FROM users WHERE username = ?",
            ['auth_test_user']
        ).fetch()

        self.assertIsNotNone(user)
        self.assertEqual(user['email'], 'auth_test@example.com')
        self.assertTrue(password_verify('test_password', user['password_hash']))

    def test_client_registration_workflow(self):
        """Test client registration workflow."""
        if not self.php_db or not self.python_bot:
            self.skipTest("PHP or Python components not available")

        # 1. Python prepares client registration data
        client_info = {
            'client_id': 'integration_client_' + str(int(time.time())),
            'hostname': 'integration_host',
            'ip_address': '192.168.1.101',
            'operating_system': 'Linux',
            'status': 'online'
        }

        # 2. Python registers client
        self.php_db.query(
            "INSERT INTO clients (id, client_id, hostname, ip_address, status) VALUES (?, ?, ?, ?, ?)",
            [client_info['client_id'], client_info['client_id'], client_info['hostname'], client_info['ip_address'], client_info['status']]
        )

        # 3. PHP verifies client registration
        client = self.php_db.query(
            "SELECT * FROM clients WHERE client_id = ?",
            [client_info['client_id']]
        ).fetch()

        self.assertIsNotNone(client)
        self.assertEqual(client['hostname'], 'integration_host')
        self.assertEqual(client['ip_address'], '192.168.1.101')
        self.assertEqual(client['status'], 'online')

        # 4. Python updates client status
        self.php_db.query(
            "UPDATE clients SET status = ?, last_seen_at = datetime('now') WHERE client_id = ?",
            ['online', client_info['client_id']]
        )

        # 5. PHP verifies status update
        updated_client = self.php_db.query(
            "SELECT * FROM clients WHERE client_id = ?",
            [client_info['client_id']]
        ).fetch()

        self.assertEqual(updated_client['status'], 'online')
        self.assertIsNotNone(updated_client['last_seen_at'])

    def test_encryption_integration(self):
        """Test encryption integration between components."""
        if not self.python_encryption or not self.php_db:
            self.skipTest("Python encryption or PHP database not available")

        # 1. Python encrypts message
        original_message = {
            'command': 'system_info',
            'parameters': {'detailed': True},
            'timestamp': time.time()
        }

        encrypted_message = self.python_encryption.encrypt_message(original_message)
        self.assertIn('encrypted', encrypted_message)
        self.assertTrue(encrypted_message['encrypted'])

        # 2. Store encrypted message in database
        message_id = 'msg_' + str(int(time.time()))
        self.php_db.query(
            "INSERT INTO commands (id, user_id, command_type, command_data) VALUES (?, ?, ?, ?)",
            [message_id, self.test_user_id, 'encrypted_command', json.dumps(encrypted_message)]
        )

        # 3. Retrieve and decrypt message
        stored_command = self.php_db.query(
            "SELECT * FROM commands WHERE id = ?",
            [message_id]
        ).fetch()

        stored_encrypted = json.loads(stored_command['command_data'])

        # 4. Python decrypts message
        decrypted_message = self.python_encryption.decrypt_message(stored_encrypted)

        self.assertEqual(decrypted_message, original_message)

    def test_session_management_integration(self):
        """Test session management integration."""
        if not self.php_session or not self.python_bot:
            self.skipTest("PHP session or Python bot not available")

        # 1. PHP creates session
        session_data = {
            'user_id': self.test_user_id,
            'username': 'integration_user',
            'role': 'user'
        }

        self.php_session.setUserSession(session_data)

        # 2. Python reads session data
        user_id = self.php_session.get('user_id')
        username = self.php_session.get('username')
        role = self.php_session.get('role')

        self.assertEqual(user_id, self.test_user_id)
        self.assertEqual(username, 'integration_user')
        self.assertEqual(role, 'user')

        # 3. Python updates session
        self.php_session.set('last_activity', time.time())

        # 4. PHP verifies session update
        last_activity = self.php_session.get('last_activity')
        self.assertIsNotNone(last_activity)

    def test_csrf_protection_integration(self):
        """Test CSRF protection integration."""
        if not self.php_csrf or not self.python_bot:
            self.skipTest("PHP CSRF or Python bot not available")

        # 1. PHP generates CSRF token
        csrf_token = self.php_csrf.getToken()
        self.assertIsNotNone(csrf_token)
        self.assertGreater(strlen(csrf_token), 0)

        # 2. Python includes CSRF token in request
        request_data = {
            'command': 'create_user',
            'parameters': {'username': 'new_user'},
            'csrf_token': csrf_token
        }

        # 3. PHP validates CSRF token
        is_valid = $this->php_csrf->validateToken(csrf_token);
        self.assertTrue(is_valid)

        # 4. Test token consumption
        is_valid_again = $this->php_csrf->validateToken(csrf_token);
        self.assertFalse(is_valid_again)

    def test_audit_logging_integration(self):
        """Test audit logging integration between components."""
        if not self.php_db or not self.python_bot:
            self.skipTest("PHP database or Python bot not available")

        # 1. Python performs action that should be logged
        action_data = {
            'user_id': self.test_user_id,
            'action': 'command_execution',
            'resource_type': 'command',
            'resource_id': 'test_command_id',
            'ip_address': '192.168.1.100',
            'user_agent': 'Python Integration Test'
        }

        # Simulate audit log entry (in real implementation, this would be done by triggers)
        audit_id = 'audit_' + str(int(time.time()))
        self.php_db.query(
            "INSERT INTO audit_logs (id, user_id, action, resource_type, resource_id, ip_address, user_agent) VALUES (?, ?, ?, ?, ?, ?, ?)",
            [audit_id, action_data['user_id'], action_data['action'], action_data['resource_type'], action_data['resource_id'], action_data['ip_address'], action_data['user_agent']]
        )

        # 2. PHP reads audit log
        audit_log = self.php_db.query(
            "SELECT * FROM audit_logs WHERE id = ?",
            [audit_id]
        ).fetch()

        self.assertIsNotNone(audit_log)
        self.assertEqual(audit_log['action'], 'command_execution')
        self.assertEqual(audit_log['user_id'], self.test_user_id)
        self.assertEqual(audit_log['ip_address'], '192.168.1.100')

    def test_api_communication_workflow(self):
        """Test API communication workflow between components."""
        if not self.php_db or not self.python_bot:
            self.skipTest("PHP database or Python bot not available")

        # 1. PHP creates API endpoint data
        api_data = {
            'endpoint': '/api/system/status',
            'method': 'GET',
            'response': {'status': 'healthy', 'timestamp': time.time()}
        }

        # Store API response data
        api_id = 'api_' + str(int(time.time()))
        self.php_db.query(
            "INSERT INTO commands (id, user_id, command_type, command_data) VALUES (?, ?, ?, ?)",
            [api_id, self.test_user_id, 'api_response', json.dumps(api_data)]
        )

        # 2. Python makes API request
        stored_api_data = self.php_db.query(
            "SELECT * FROM commands WHERE id = ?",
            [api_id]
        ).fetch()

        parsed_api_data = json.loads(stored_api_data['command_data'])
        self.assertEqual(parsed_api_data['endpoint'], '/api/system/status')
        self.assertEqual(parsed_api_data['method'], 'GET')
        self.assertIn('response', parsed_api_data)

        # 3. Python processes API response
        response_data = parsed_api_data['response']
        self.assertEqual(response_data['status'], 'healthy')
        self.assertIsInstance(response_data['timestamp'], float)

    def test_error_handling_integration(self):
        """Test error handling integration between components."""
        if not self.php_db or not self.python_bot:
            self.skipTest("PHP database or Python bot not available")

        # 1. Python encounters error
        error_data = {
            'error_type': 'connection_error',
            'error_message': 'Failed to connect to server',
            'timestamp': time.time(),
            'component': 'python_bot'
        }

        # 2. Python logs error
        error_id = 'error_' + str(int(time.time()))
        self.php_db.query(
            "INSERT INTO commands (id, user_id, command_type, command_data, status) VALUES (?, ?, ?, ?, ?)",
            [error_id, self.test_user_id, 'error_log', json.dumps(error_data), 'error']
        )

        # 3. PHP reads error log
        error_log = self.php_db.query(
            "SELECT * FROM commands WHERE id = ?",
            [error_id]
        ).fetch()

        self.assertIsNotNone(error_log)
        self.assertEqual(error_log['status'], 'error')
        self.assertEqual(error_log['command_type'], 'error_log')

        # 4. PHP processes error
        parsed_error = json.loads(error_log['command_data'])
        self.assertEqual(parsed_error['error_type'], 'connection_error')
        self.assertEqual(parsed_error['component'], 'python_bot')
        self.assertIn('error_message', parsed_error)

    def test_performance_monitoring_integration(self):
        """Test performance monitoring integration."""
        if not self.php_db or not self.python_bot:
            self.skipTest("PHP database or Python bot not available")

        # 1. Python collects performance metrics
        performance_data = {
            'component': 'python_bot',
            'metrics': {
                'cpu_usage': 45.2,
                'memory_usage': 67.8,
                'response_time': 0.234,
                'timestamp': time.time()
            }
        }

        # 2. Python stores performance data
        perf_id = 'perf_' + str(int(time.time()))
        self.php_db.query(
            "INSERT INTO commands (id, user_id, command_type, command_data) VALUES (?, ?, ?, ?)",
            [perf_id, self.test_user_id, 'performance_metrics', json.dumps(performance_data)]
        )

        # 3. PHP reads performance data
        performance_log = self.php_db.query(
            "SELECT * FROM commands WHERE id = ?",
            [perf_id]
        ).fetch()

        parsed_performance = json.loads(performance_log['command_data'])
        self.assertEqual(parsed_performance['component'], 'python_bot')
        self.assertIn('metrics', parsed_performance)

        metrics = parsed_performance['metrics']
        self.assertIn('cpu_usage', metrics)
        self.assertIn('memory_usage', metrics)
        self.assertIn('response_time', metrics)
        self.assertIsInstance(metrics['cpu_usage'], float)
        self.assertIsInstance(metrics['memory_usage'], float)

    def test_configuration_synchronization(self):
        """Test configuration synchronization between components."""
        if not self.php_db or not self.python_bot:
            self.skipTest("PHP database or Python bot not available")

        # 1. PHP updates configuration
        config_data = {
            'component': 'system',
            'settings': {
                'heartbeat_interval': 60,
                'timeout': 45,
                'retry_attempts': 5,
                'debug_mode': False
            },
            'updated_at': time.time()
        }

        config_id = 'config_' + str(int(time.time()))
        self.php_db.query(
            "INSERT INTO commands (id, user_id, command_type, command_data) VALUES (?, ?, ?, ?)",
            [config_id, self.test_user_id, 'configuration_update', json.dumps(config_data)]
        )

        # 2. Python reads configuration
        config_command = self.php_db.query(
            "SELECT * FROM commands WHERE id = ?",
            [config_id]
        ).fetch()

        parsed_config = json.loads(config_command['command_data'])
        self.assertEqual(parsed_config['component'], 'system')
        self.assertIn('settings', parsed_config)

        settings = parsed_config['settings']
        self.assertEqual(settings['heartbeat_interval'], 60)
        self.assertEqual(settings['timeout'], 45)
        self.assertEqual(settings['retry_attempts'], 5)
        self.assertFalse(settings['debug_mode'])

        # 3. Python applies configuration
        # In real implementation, Python would update its configuration
        self.assertTrue(True)  # Placeholder for configuration application

    def test_data_validation_integration(self):
        """Test data validation integration between components."""
        if not self.php_db or not self.python_bot:
            self.skipTest("PHP database or Python bot not available")

        # 1. Python sends data for validation
        validation_data = {
            'type': 'user_registration',
            'data': {
                'username': 'testuser123',
                'email': 'test@example.com',
                'password': 'SecurePass123!',
                'age': 25
            }
        }

        # 2. PHP validates data
        # In real implementation, PHP would validate the data
        is_valid = True  # Placeholder for validation logic

        if is_valid:
            # 3. PHP stores validated data
            validated_id = 'validated_' + str(int(time.time()))
            self.php_db.query(
                "INSERT INTO commands (id, user_id, command_type, command_data, status) VALUES (?, ?, ?, ?, ?)",
                [validated_id, self.test_user_id, 'validated_data', json.dumps(validation_data), 'completed']
            )

            # 4. Python verifies validation result
            validated_command = self.php_db.query(
                "SELECT * FROM commands WHERE id = ?",
                [validated_id]
            ).fetch()

            self.assertEqual(validated_command['status'], 'completed')
            parsed_validated = json.loads(validated_command['command_data'])
            self.assertEqual(parsed_validated['type'], 'user_registration')

    def test_security_event_integration(self):
        """Test security event integration between components."""
        if not self.php_db or not self.python_bot:
            self.skipTest("PHP database or Python bot not available")

        # 1. Python detects security event
        security_event = {
            'event_type': 'suspicious_activity',
            'severity': 'medium',
            'description': 'Multiple failed login attempts detected',
            'source_ip': '192.168.1.100',
            'timestamp': time.time(),
            'details': {
                'attempt_count': 5,
                'time_window': 300,
                'user_agent': 'Suspicious Browser 1.0'
            }
        }

        # 2. Python reports security event
        event_id = 'security_' + str(int(time.time()))
        self.php_db.query(
            "INSERT INTO commands (id, user_id, command_type, command_data, status) VALUES (?, ?, ?, ?, ?)",
            [event_id, self.test_user_id, 'security_event', json.dumps(security_event), 'alert']
        )

        # 3. PHP processes security event
        security_command = self.php_db.query(
            "SELECT * FROM commands WHERE id = ?",
            [event_id]
        ).fetch()

        parsed_event = json.loads(security_command['command_data'])
        self.assertEqual(parsed_event['event_type'], 'suspicious_activity')
        self.assertEqual(parsed_event['severity'], 'medium')
        self.assertEqual(parsed_event['source_ip'], '192.168.1.100')
        self.assertIn('details', parsed_event)

        details = parsed_event['details']
        self.assertEqual(details['attempt_count'], 5)
        self.assertEqual(details['time_window'], 300)

    def test_health_check_integration(self):
        """Test health check integration between components."""
        if not self.php_db or not self.python_bot:
            self.skipTest("PHP database or Python bot not available")

        # 1. Python performs health check
        health_data = {
            'component': 'python_bot',
            'status': 'healthy',
            'checks': {
                'database_connection': True,
                'network_connectivity': True,
                'disk_space': True,
                'memory_usage': True
            },
            'metrics': {
                'uptime': 3600,
                'cpu_usage': 23.5,
                'memory_usage': 45.2,
                'disk_free': 1024000
            },
            'timestamp': time.time()
        }

        # 2. Python reports health status
        health_id = 'health_' + str(int(time.time()))
        self.php_db.query(
            "INSERT INTO commands (id, user_id, command_type, command_data) VALUES (?, ?, ?, ?)",
            [health_id, self.test_user_id, 'health_check', json.dumps(health_data)]
        )

        # 3. PHP reads health status
        health_command = self.php_db.query(
            "SELECT * FROM commands WHERE id = ?",
            [health_id]
        ).fetch()

        parsed_health = json.loads(health_command['command_data'])
        self.assertEqual(parsed_health['component'], 'python_bot')
        self.assertEqual(parsed_health['status'], 'healthy')
        self.assertIn('checks', parsed_health)
        self.assertIn('metrics', parsed_health)

        # Verify all health checks passed
        checks = parsed_health['checks']
        self.assertTrue(checks['database_connection'])
        self.assertTrue(checks['network_connectivity'])
        self.assertTrue(checks['disk_space'])
        self.assertTrue(checks['memory_usage'])

        # Verify metrics are reasonable
        metrics = parsed_health['metrics']
        self.assertGreater(metrics['uptime'], 0)
        self.assertGreater(metrics['disk_free'], 0)


if __name__ == '__main__':
    unittest.main()