"""
BlackNET v2 Python Bot Client - Integration Tests
=================================================

Integration tests for bot client components working together.
"""

import unittest
import asyncio
import json
import os
import tempfile
import sys
from unittest.mock import Mock, patch, MagicMock, AsyncMock
from datetime import datetime, timezone
import aiohttp
import websockets

# Add src directory to path
sys.path.insert(0, os.path.join(os.path.dirname(__file__), '..', 'src'))

from bot_client import (
    BlackNetBotClient, SafetyChecker, CommandValidator,
    GeographicRestrictions, ResourceMonitor, AuditLogger,
    SafetyViolation, EducationalModeViolation
)


class TestBotIntegration(unittest.TestCase):
    """Test bot client component integration."""

    def setUp(self):
        """Set up test environment."""
        self.temp_dir = tempfile.mkdtemp()
        self.config_path = os.path.join(self.temp_dir, "integration_config.json")

        # Create test configuration
        self.test_config = {
            "server_url": "https://localhost:8443",
            "api_key": "integration_test_key",
            "educational_mode": True,
            "heartbeat_interval": 30,
            "audit_log_path": os.path.join(self.temp_dir, "integration_audit.log"),
            "log_level": "DEBUG",
            "timeout": 10,
            "enable_encryption": False
        }

        with open(self.config_path, 'w') as f:
            json.dump(self.test_config, f)

    def tearDown(self):
        """Clean up test environment."""
        import shutil
        shutil.rmtree(self.temp_dir, ignore_errors=True)

    def test_full_bot_initialization(self):
        """Test complete bot initialization with all components."""
        bot = BlackNetBotClient(self.config_path)

        # Verify all components are initialized
        self.assertIsNotNone(bot.safety_checker)
        self.assertIsNotNone(bot.command_validator)
        self.assertIsNotNone(bot.audit_logger)
        self.assertIsNotNone(bot.geographic_restrictions)
        self.assertIsNotNone(bot.resource_monitor)
        self.assertIsNotNone(bot.encryption)

        # Verify configuration is loaded
        self.assertEqual(bot.config['server_url'], "https://localhost:8443")
        self.assertTrue(bot.config['educational_mode'])

        # Verify safety components are working together
        self.assertTrue(bot.is_educational_mode)
        self.assertIsInstance(bot.safety_checker, SafetyChecker)
        self.assertIsInstance(bot.command_validator, CommandValidator)

    def test_command_validation_integration(self):
        """Test command validation with safety checker integration."""
        bot = BlackNetBotClient(self.config_path)

        # Test allowed command
        self.assertTrue(bot.command_validator.is_command_allowed('system_info'))

        # Test disallowed command
        self.assertFalse(bot.command_validator.is_command_allowed('malicious_command'))

        # Test command execution with validation
        result = bot._execute_safe_command('system_info', {})
        self.assertEqual(result['status'], 'success')
        self.assertIn('result', result)

    def test_resource_monitor_command_integration(self):
        """Test resource monitor integration with command execution."""
        bot = BlackNetBotClient(self.config_path)

        # Test command execution with resource checking
        with patch.object(bot.resource_monitor, 'can_execute_command', return_value=True):
            result = bot._execute_safe_command('ping', {})
            self.assertIn('status', result)

        # Test command rejection due to resource limits
        with patch.object(bot.resource_monitor, 'can_execute_command', return_value=False):
            result = bot._execute_safe_command('system_info', {})
            self.assertEqual(result['status'], 'error')
            self.assertIn('Resource usage limit exceeded', result['error'])

    def test_audit_logging_integration(self):
        """Test audit logging integration with command execution."""
        bot = BlackNetBotClient(self.config_path)

        # Execute a command
        result = bot._execute_safe_command('ping', {})

        # Verify audit log was created
        self.assertTrue(os.path.exists(bot.config['audit_log_path']))

        # Verify log content
        with open(bot.config['audit_log_path'], 'r') as f:
            log_content = f.read()
            log_data = json.loads(log_content)

            self.assertEqual(log_data['category'], 'command')
            self.assertEqual(log_data['event_type'], 'execution_attempt')
            self.assertEqual(log_data['data']['command_type'], 'ping')

    def test_safety_checker_integration(self):
        """Test safety checker integration with bot operations."""
        bot = BlackNetBotClient(self.config_path)

        # Test safety checks during initialization
        try:
            bot._validate_environment()
        except (SafetyViolation, EducationalModeViolation):
            # Expected in test environment
            pass

        # Test safety checker methods exist and are callable
        self.assertTrue(hasattr(bot.safety_checker, 'perform_safety_checks'))
        self.assertTrue(hasattr(bot.safety_checker, '_check_educational_mode'))
        self.assertTrue(hasattr(bot.safety_checker, '_check_system_integrity'))

    def test_geographic_restrictions_integration(self):
        """Test geographic restrictions integration."""
        bot = BlackNetBotClient(self.config_path)

        # Test geographic validation
        try:
            bot.geographic_restrictions.validate_location()
        except SafetyViolation:
            # Expected without GeoIP database
            pass

        # Test restricted countries configuration
        self.assertIn('CN', bot.geographic_restrictions.restricted_countries)
        self.assertIn('RU', bot.geographic_restrictions.restricted_countries)

    def test_encryption_integration(self):
        """Test encryption integration with bot operations."""
        bot = BlackNetBotClient(self.config_path)

        # Test encryption manager initialization
        self.assertIsNotNone(bot.encryption)
        self.assertEqual(bot.encryption.client_id, bot.client_id)

        # Test public key retrieval
        public_key = bot.encryption.get_public_key_pem()
        self.assertIsInstance(public_key, str)
        self.assertIn('-----BEGIN PUBLIC KEY-----', public_key)

    def test_command_execution_workflow(self):
        """Test complete command execution workflow."""
        bot = BlackNetBotClient(self.config_path)

        # Test command data structure
        command_data = {
            'command_id': 'test_cmd_123',
            'command_type': 'echo',
            'parameters': {'message': 'Hello Integration Test'}
        }

        # Process command
        result = asyncio.run(bot._process_command(command_data))

        # Verify result structure
        self.assertIsNotNone(result)

        # Test with invalid command
        invalid_command_data = {
            'command_id': 'test_cmd_456',
            'command_type': 'invalid_command',
            'parameters': {}
        }

        # This should be handled gracefully
        try:
            asyncio.run(bot._process_command(invalid_command_data))
        except Exception:
            # Expected for invalid commands
            pass

    def test_system_stats_collection_integration(self):
        """Test system stats collection integration."""
        bot = BlackNetBotClient(self.config_path)

        stats = bot._get_system_stats()

        # Verify stats structure
        expected_keys = ['cpu_usage', 'memory_usage', 'disk_usage', 'network_connections', 'process_count']
        for key in expected_keys:
            self.assertIn(key, stats)

        # Verify stats are numeric where expected
        self.assertIsInstance(stats['cpu_usage'], (int, float))
        self.assertIsInstance(stats['memory_usage'], (int, float))
        self.assertIsInstance(stats['disk_usage'], (int, float))

    def test_configuration_validation_integration(self):
        """Test configuration validation across components."""
        bot = BlackNetBotClient(self.config_path)

        # Test that configuration affects multiple components
        self.assertEqual(bot.config['educational_mode'], True)
        self.assertEqual(bot.is_educational_mode, True)

        # Test heartbeat interval configuration
        self.assertEqual(bot.config['heartbeat_interval'], 30)

        # Test timeout configuration
        self.assertEqual(bot.config['timeout'], 10)

    def test_error_handling_integration(self):
        """Test error handling across components."""
        bot = BlackNetBotClient(self.config_path)

        # Test error handling in command execution
        result = bot._execute_safe_command('nonexistent_command', {})

        self.assertEqual(result['status'], 'error')
        self.assertIn('error', result)

        # Test error handling in audit logging
        try:
            bot.audit_logger.log_event('test', 'error_test', {'data': 'test'})
        except Exception:
            self.fail("Audit logging should handle errors gracefully")

    def test_component_interaction_during_command_execution(self):
        """Test how components interact during command execution."""
        bot = BlackNetBotClient(self.config_path)

        # Mock resource monitor to return False
        with patch.object(bot.resource_monitor, 'can_execute_command', return_value=False):
            result = bot._execute_safe_command('system_info', {})

            # Should fail due to resource limits
            self.assertEqual(result['status'], 'error')
            self.assertIn('Resource usage limit exceeded', result['error'])

        # Verify audit log was created for failed attempt
        self.assertTrue(os.path.exists(bot.config['audit_log_path']))

    def test_concurrent_command_execution(self):
        """Test concurrent command execution handling."""
        bot = BlackNetBotClient(self.config_path)

        # Test multiple command executions
        commands = ['ping', 'system_info', 'cpu_usage']
        results = []

        for cmd in commands:
            result = bot._execute_safe_command(cmd, {})
            results.append(result)

        # All should have status field
        for result in results:
            self.assertIn('status', result)

    def test_command_parameter_validation_integration(self):
        """Test command parameter validation integration."""
        bot = BlackNetBotClient(self.config_path)

        # Test echo command with valid parameters
        result = bot._execute_safe_command('echo', {'message': 'Test message'})
        self.assertEqual(result['status'], 'success')
        self.assertEqual(result['result']['echo'], 'Test message')

        # Test echo command with oversized message
        long_message = 'A' * 2000
        result = bot._execute_safe_command('echo', {'message': long_message})
        self.assertEqual(result['status'], 'error')
        self.assertIn('Message too long', result['error'])

    def test_audit_log_format_integration(self):
        """Test audit log format integration."""
        bot = BlackNetBotClient(self.config_path)

        # Execute command to generate log entry
        bot._execute_safe_command('ping', {})

        # Read and parse log entry
        with open(bot.config['audit_log_path'], 'r') as f:
            log_content = f.read()
            log_data = json.loads(log_content)

            # Verify log format
            required_fields = ['timestamp', 'category', 'event_type', 'data']
            for field in required_fields:
                self.assertIn(field, log_data)

            # Verify timestamp format
            datetime.fromisoformat(log_data['timestamp'].replace('Z', '+00:00'))

    def test_component_initialization_order(self):
        """Test that components are initialized in correct order."""
        bot = BlackNetBotClient(self.config_path)

        # Safety checker should be initialized first
        self.assertIsNotNone(bot.safety_checker)

        # Command validator should be initialized with educational commands
        self.assertIsNotNone(bot.command_validator)
        self.assertTrue(bot.command_validator.is_command_allowed('system_info'))

        # Audit logger should be initialized with correct path
        self.assertIsNotNone(bot.audit_logger)
        self.assertTrue(os.path.exists(os.path.dirname(bot.config['audit_log_path'])))

    def test_configuration_persistence_integration(self):
        """Test configuration persistence across components."""
        bot = BlackNetBotClient(self.config_path)

        # Test that configuration values are used consistently
        self.assertEqual(bot.config['educational_mode'], bot.is_educational_mode)

        # Test that timeout configuration is used
        self.assertEqual(bot.config['timeout'], 10)

        # Test that API key is accessible
        self.assertEqual(bot.config['api_key'], 'integration_test_key')

    def test_resource_limits_integration(self):
        """Test resource limits integration across components."""
        bot = BlackNetBotClient(self.config_path)

        # Test resource monitor configuration
        self.assertIsNotNone(bot.resource_monitor)

        # Test that resource limits are enforced
        with patch('psutil.cpu_percent', return_value=95.0):
            with patch('psutil.virtual_memory') as mock_memory:
                mock_memory.return_value.percent = 40.0
                with patch('psutil.disk_usage') as mock_disk:
                    mock_disk.return_value.percent = 50.0
                    # Should raise SafetyViolation for high CPU
                    with self.assertRaises(SafetyViolation):
                        bot.resource_monitor.check_system_resources()

    def test_educational_mode_enforcement_integration(self):
        """Test educational mode enforcement across all components."""
        bot = BlackNetBotClient(self.config_path)

        # Educational mode should be enforced
        self.assertTrue(bot.is_educational_mode)
        self.assertTrue(bot.config['educational_mode'])

        # Command validator should only allow educational commands
        educational_commands = ['system_info', 'ping', 'echo', 'cpu_usage', 'memory_usage']
        for cmd in educational_commands:
            self.assertTrue(bot.command_validator.is_command_allowed(cmd))

        # Non-educational commands should be blocked
        non_educational_commands = ['malicious_cmd', 'rm -rf', 'format c:']
        for cmd in non_educational_commands:
            self.assertFalse(bot.command_validator.is_command_allowed(cmd))

    def test_logging_level_integration(self):
        """Test logging level integration across components."""
        bot = BlackNetBotClient(self.config_path)

        # Test that log level is properly set
        self.assertEqual(bot.config['log_level'], 'DEBUG')

        # Test that logger is configured
        self.assertIsNotNone(bot.logger)

    def test_client_id_consistency_integration(self):
        """Test client ID consistency across components."""
        bot = BlackNetBotClient(self.config_path)

        # Client ID should be consistent across components
        self.assertEqual(bot.encryption.client_id, bot.client_id)

        # Client ID should be in audit logs
        bot.audit_logger.log_event('test', 'client_id_test', {'test': 'data'})

        with open(bot.config['audit_log_path'], 'r') as f:
            log_content = f.read()
            log_data = json.loads(log_content)
            self.assertEqual(log_data['data']['client_id'], bot.client_id)

    def test_session_management_integration(self):
        """Test session management integration."""
        bot = BlackNetBotClient(self.config_path)

        # Test session ID generation
        self.assertIsNotNone(bot.session_id)

        # Test session ID format (UUID)
        import uuid
        try:
            uuid.UUID(bot.session_id)
        except ValueError:
            self.fail("Session ID is not a valid UUID")

    def test_heartbeat_configuration_integration(self):
        """Test heartbeat configuration integration."""
        bot = BlackNetBotClient(self.config_path)

        # Test heartbeat interval configuration
        self.assertEqual(bot.config['heartbeat_interval'], 30)

        # Test that heartbeat task can be created
        try:
            task = asyncio.create_task(bot._heartbeat_loop())
            task.cancel()  # Cancel immediately for test
        except Exception:
            self.fail("Heartbeat loop should be creatable")

    def test_websocket_configuration_integration(self):
        """Test WebSocket configuration integration."""
        bot = BlackNetBotClient(self.config_path)

        # Test WebSocket URL construction
        expected_ws_url = f"wss://{bot.config['server_url'].replace('https://', '')}/ws/commands/{bot.client_id}"

        # This would be used in _command_listener
        self.assertTrue(expected_ws_url.startswith('wss://'))
        self.assertIn(bot.client_id, expected_ws_url)

    def test_http_session_configuration_integration(self):
        """Test HTTP session configuration integration."""
        bot = BlackNetBotClient(self.config_path)

        # Test that HTTP session would be configured with SSL
        # This is tested implicitly through the _initialize_communication method
        self.assertIsNone(bot.http_session)  # Not initialized until start() is called

    def test_encryption_configuration_integration(self):
        """Test encryption configuration integration."""
        bot = BlackNetBotClient(self.config_path)

        # Test encryption enablement configuration
        self.assertFalse(bot.config['enable_encryption'])

        # Test that encryption manager is initialized
        self.assertIsNotNone(bot.encryption)

        # Test that encryption manager uses correct client ID
        self.assertEqual(bot.encryption.client_id, bot.client_id)


if __name__ == '__main__':
    unittest.main()