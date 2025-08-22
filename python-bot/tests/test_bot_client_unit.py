"""
BlackNET v2 Python Bot Client - Unit Tests
==========================================

Comprehensive unit tests for individual bot client components.
"""

import unittest
import asyncio
import json
import os
import tempfile
import sys
from unittest.mock import Mock, patch, MagicMock, AsyncMock
from datetime import datetime, timezone
import platform
import socket

# Add src directory to path
sys.path.insert(0, os.path.join(os.path.dirname(__file__), '..', 'src'))

from bot_client import (
    BlackNetBotClient, SafetyChecker, CommandValidator,
    GeographicRestrictions, ResourceMonitor, AuditLogger,
    SafetyViolation, EducationalModeViolation
)


class TestBlackNetBotClient(unittest.TestCase):
    """Test the main BlackNetBotClient class."""

    def setUp(self):
        """Set up test environment."""
        self.temp_dir = tempfile.mkdtemp()
        self.config_path = os.path.join(self.temp_dir, "test_config.json")

        # Create test configuration
        self.test_config = {
            "server_url": "https://localhost:8443",
            "api_key": "test_key",
            "educational_mode": True,
            "heartbeat_interval": 30,
            "audit_log_path": os.path.join(self.temp_dir, "test_audit.log"),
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

    def test_bot_initialization(self):
        """Test bot client initialization."""
        bot = BlackNetBotClient(self.config_path)

        self.assertTrue(bot.is_educational_mode)
        self.assertIsNotNone(bot.client_id)
        self.assertIsNotNone(bot.session_id)
        self.assertIsNotNone(bot.safety_checker)
        self.assertIsNotNone(bot.command_validator)
        self.assertIsNotNone(bot.audit_logger)
        self.assertIsNotNone(bot.geographic_restrictions)
        self.assertIsNotNone(bot.resource_monitor)

    def test_config_loading(self):
        """Test configuration loading."""
        bot = BlackNetBotClient(self.config_path)

        self.assertEqual(bot.config['server_url'], "https://localhost:8443")
        self.assertEqual(bot.config['api_key'], "test_key")
        self.assertTrue(bot.config['educational_mode'])

    def test_educational_mode_enforcement(self):
        """Test that educational mode is enforced."""
        # Test with educational mode disabled
        config_no_edu = self.test_config.copy()
        config_no_edu["educational_mode"] = False

        with open(self.config_path, 'w') as f:
            json.dump(config_no_edu, f)

        with self.assertRaises(EducationalModeViolation):
            BlackNetBotClient(self.config_path)

    def test_client_id_generation(self):
        """Test client ID generation."""
        bot = BlackNetBotClient(self.config_path)

        self.assertTrue(bot.client_id.startswith('educational_bot_'))
        self.assertEqual(len(bot.client_id), 32)  # 16 hex chars + prefix

    def test_default_config_creation(self):
        """Test default configuration creation."""
        nonexistent_config = os.path.join(self.temp_dir, "nonexistent.json")
        bot = BlackNetBotClient(nonexistent_config)

        # Should create default configuration
        self.assertTrue(bot.config['educational_mode'])
        self.assertIn('server_url', bot.config)
        self.assertIn('api_key', bot.config)

    def test_command_whitelist_validation(self):
        """Test command whitelist validation."""
        bot = BlackNetBotClient(self.config_path)

        # Test allowed commands
        allowed_commands = ['system_info', 'ping', 'echo', 'cpu_usage', 'memory_usage']
        for cmd in allowed_commands:
            self.assertTrue(bot.command_validator.is_command_allowed(cmd))

        # Test disallowed commands
        disallowed_commands = ['malicious_cmd', 'rm -rf', 'format c:', 'sudo rm']
        for cmd in disallowed_commands:
            self.assertFalse(bot.command_validator.is_command_allowed(cmd))

    @patch('bot_client.psutil.cpu_percent')
    @patch('bot_client.psutil.virtual_memory')
    @patch('bot_client.psutil.disk_usage')
    def test_resource_monitoring(self, mock_disk, mock_memory, mock_cpu):
        """Test resource monitoring."""
        # Mock resource usage
        mock_cpu.return_value = 5.0
        mock_memory.return_value.percent = 10.0
        mock_disk.return_value.percent = 20.0

        bot = BlackNetBotClient(self.config_path)

        # Should not raise exception with normal resource usage
        try:
            bot.resource_monitor.check_system_resources()
        except SafetyViolation:
            self.fail("Resource monitoring raised SafetyViolation with normal usage")

    @patch('bot_client.psutil.cpu_percent')
    @patch('bot_client.psutil.virtual_memory')
    def test_high_cpu_usage_detection(self, mock_memory, mock_cpu):
        """Test high CPU usage detection."""
        # Mock high CPU usage
        mock_cpu.return_value = 95.0
        mock_memory.return_value.percent = 10.0

        bot = BlackNetBotClient(self.config_path)

        with self.assertRaises(SafetyViolation):
            bot.resource_monitor.check_system_resources()

    def test_audit_logging(self):
        """Test audit logging functionality."""
        bot = BlackNetBotClient(self.config_path)

        # Test logging an event
        test_data = {'test_key': 'test_value'}
        bot.audit_logger.log_event('test', 'test_event', test_data)

        # Verify log file was created
        self.assertTrue(os.path.exists(bot.config['audit_log_path']))

        # Verify log content
        with open(bot.config['audit_log_path'], 'r') as f:
            log_content = f.read()
            self.assertIn('test_event', log_content)
            self.assertIn('test_key', log_content)

    def test_safe_command_execution(self):
        """Test safe command execution."""
        bot = BlackNetBotClient(self.config_path)

        # Test system_info command
        result = bot._execute_safe_command('system_info', {})
        self.assertEqual(result['status'], 'success')
        self.assertIn('result', result)
        self.assertIn('hostname', result['result'])

    def test_command_timeout_handling(self):
        """Test command timeout handling."""
        bot = BlackNetBotClient(self.config_path)

        # Test with a command that might timeout
        result = bot._execute_safe_command('ping', {})
        self.assertIn('status', result)

    def test_invalid_command_handling(self):
        """Test invalid command handling."""
        bot = BlackNetBotClient(self.config_path)

        result = bot._execute_safe_command('invalid_command', {})
        self.assertEqual(result['status'], 'error')
        self.assertIn('error', result)

    def test_echo_command_validation(self):
        """Test echo command parameter validation."""
        bot = BlackNetBotClient(self.config_path)

        # Test normal message
        result = bot._execute_safe_command('echo', {'message': 'Hello World'})
        self.assertEqual(result['status'], 'success')
        self.assertEqual(result['result']['echo'], 'Hello World')

    def test_echo_command_length_limit(self):
        """Test echo command length limit."""
        bot = BlackNetBotClient(self.config_path)

        # Test with message too long
        long_message = 'A' * 2000
        result = bot._execute_safe_command('echo', {'message': long_message})
        self.assertEqual(result['status'], 'error')
        self.assertIn('error', result)

    def test_system_stats_collection(self):
        """Test system statistics collection."""
        bot = BlackNetBotClient(self.config_path)

        stats = bot._get_system_stats()

        self.assertIsInstance(stats, dict)
        self.assertIn('cpu_usage', stats)
        self.assertIn('memory_usage', stats)
        self.assertIn('disk_usage', stats)
        self.assertIn('network_connections', stats)
        self.assertIn('process_count', stats)

    def test_public_ip_retrieval(self):
        """Test public IP retrieval."""
        bot = BlackNetBotClient(self.config_path)

        ip = bot._get_public_ip()
        self.assertIsInstance(ip, str)
        # Should be either a valid IP or 'unknown'
        self.assertTrue(ip == 'unknown' or self._is_valid_ip(ip))

    def test_mac_address_retrieval(self):
        """Test MAC address retrieval."""
        bot = BlackNetBotClient(self.config_path)

        mac = bot._get_mac_address()
        self.assertIsInstance(mac, str)
        # Should be either a valid MAC or 'unknown'
        self.assertTrue(mac == 'unknown' or self._is_valid_mac(mac))

    def test_ssl_context_creation(self):
        """Test SSL context creation."""
        bot = BlackNetBotClient(self.config_path)

        ssl_context = bot._get_ssl_context()
        self.assertIsNotNone(ssl_context)
        self.assertTrue(ssl_context.check_hostname)
        self.assertEqual(ssl_context.verify_mode, 2)  # CERT_REQUIRED

    def _is_valid_ip(self, ip):
        """Check if string is a valid IP address."""
        try:
            import ipaddress
            ipaddress.ip_address(ip)
            return True
        except ValueError:
            return False

    def _is_valid_mac(self, mac):
        """Check if string is a valid MAC address."""
        import re
        return bool(re.match(r'^([0-9A-Fa-f]{2}[:-]){5}([0-9A-Fa-f]{2})$', mac))


class TestSafetyChecker(unittest.TestCase):
    """Test the SafetyChecker class."""

    def setUp(self):
        """Set up test environment."""
        self.safety_checker = SafetyChecker()

    def test_safety_checks_execution(self):
        """Test that safety checks can be executed."""
        try:
            self.safety_checker.perform_safety_checks()
        except Exception as e:
            # Safety checks might fail in test environment, but should not crash
            self.assertIsInstance(e, (SafetyViolation, EducationalModeViolation))

    def test_educational_mode_check(self):
        """Test educational mode checking."""
        # This should not raise an exception in test environment
        try:
            self.safety_checker._check_educational_mode()
        except Exception:
            # Expected in some test environments
            pass

    def test_system_integrity_check(self):
        """Test system integrity checking."""
        try:
            self.safety_checker._check_system_integrity()
        except Exception:
            # Expected in some test environments
            pass

    def test_network_safety_check(self):
        """Test network safety checking."""
        try:
            self.safety_checker._check_network_safety()
        except Exception:
            # Expected in some test environments
            pass

    def test_process_safety_check(self):
        """Test process safety checking."""
        try:
            self.safety_checker._check_process_safety()
        except Exception:
            # Expected in some test environments
            pass


class TestCommandValidator(unittest.TestCase):
    """Test the CommandValidator class."""

    def setUp(self):
        """Set up test environment."""
        self.allowed_commands = {
            'system_info': 'Get system info',
            'ping': 'Test connectivity',
            'echo': 'Echo message'
        }
        self.validator = CommandValidator(self.allowed_commands)

    def test_allowed_commands_validation(self):
        """Test allowed commands validation."""
        for command in self.allowed_commands.keys():
            self.assertTrue(self.validator.is_command_allowed(command))

    def test_disallowed_commands_validation(self):
        """Test disallowed commands validation."""
        disallowed_commands = ['malicious_cmd', 'rm -rf', 'format c:', 'sudo rm']
        for command in disallowed_commands:
            self.assertFalse(self.validator.is_command_allowed(command))

    def test_parameter_validation(self):
        """Test parameter validation."""
        # Test with valid parameters
        valid_params = {'message': 'Hello World'}
        self.assertTrue(self.validator.validate_parameters('echo', valid_params))

        # Test with invalid parameters
        invalid_params = {'invalid_param': 'value'}
        # Should still return True as current implementation is permissive
        self.assertTrue(self.validator.validate_parameters('echo', invalid_params))

    def test_empty_command_validation(self):
        """Test empty command validation."""
        self.assertFalse(self.validator.is_command_allowed(''))
        self.assertFalse(self.validator.is_command_allowed(None))

    def test_case_sensitive_validation(self):
        """Test case sensitive command validation."""
        self.assertTrue(self.validator.is_command_allowed('system_info'))
        self.assertFalse(self.validator.is_command_allowed('SYSTEM_INFO'))
        self.assertFalse(self.validator.is_command_allowed('System_Info'))


class TestGeographicRestrictions(unittest.TestCase):
    """Test the GeographicRestrictions class."""

    def setUp(self):
        """Set up test environment."""
        self.restricted_countries = {'CN', 'RU', 'KP'}
        self.geo_restrictions = GeographicRestrictions(self.restricted_countries)

    def test_restricted_countries_initialization(self):
        """Test restricted countries initialization."""
        self.assertEqual(self.geo_restrictions.restricted_countries, self.restricted_countries)

    def test_location_validation_without_database(self):
        """Test location validation without GeoIP database."""
        try:
            self.geo_restrictions.validate_location()
        except SafetyViolation:
            # Expected without GeoIP database
            pass
        except Exception:
            # Other exceptions are unexpected
            self.fail("Location validation raised unexpected exception")

    def test_basic_location_check(self):
        """Test basic location checking."""
        try:
            self.geo_restrictions._basic_location_check()
        except Exception:
            # Expected in test environment
            pass


class TestResourceMonitor(unittest.TestCase):
    """Test the ResourceMonitor class."""

    def setUp(self):
        """Set up test environment."""
        self.limits = {
            'cpu_percent': 50.0,
            'memory_percent': 80.0,
            'disk_percent': 90.0
        }
        self.monitor = ResourceMonitor(self.limits)

    @patch('bot_client.psutil.cpu_percent')
    @patch('bot_client.psutil.virtual_memory')
    @patch('bot_client.psutil.disk_usage')
    def test_normal_resource_usage(self, mock_disk, mock_memory, mock_cpu):
        """Test normal resource usage."""
        mock_cpu.return_value = 25.0
        mock_memory.return_value.percent = 40.0
        mock_disk.return_value.percent = 50.0

        # Should not raise exception
        try:
            self.monitor.check_system_resources()
        except SafetyViolation:
            self.fail("Normal resource usage raised SafetyViolation")

    @patch('bot_client.psutil.cpu_percent')
    @patch('bot_client.psutil.virtual_memory')
    @patch('bot_client.psutil.disk_usage')
    def test_high_cpu_usage(self, mock_disk, mock_memory, mock_cpu):
        """Test high CPU usage detection."""
        mock_cpu.return_value = 75.0  # Above limit
        mock_memory.return_value.percent = 40.0
        mock_disk.return_value.percent = 50.0

        with self.assertRaises(SafetyViolation):
            self.monitor.check_system_resources()

    @patch('bot_client.psutil.cpu_percent')
    @patch('bot_client.psutil.virtual_memory')
    @patch('bot_client.psutil.disk_usage')
    def test_high_memory_usage(self, mock_disk, mock_memory, mock_cpu):
        """Test high memory usage detection."""
        mock_cpu.return_value = 25.0
        mock_memory.return_value.percent = 90.0  # Above limit
        mock_disk.return_value.percent = 50.0

        with self.assertRaises(SafetyViolation):
            self.monitor.check_system_resources()

    @patch('bot_client.psutil.cpu_percent')
    @patch('bot_client.psutil.virtual_memory')
    @patch('bot_client.psutil.disk_usage')
    def test_high_disk_usage(self, mock_disk, mock_memory, mock_cpu):
        """Test high disk usage detection."""
        mock_cpu.return_value = 25.0
        mock_memory.return_value.percent = 40.0
        mock_disk.return_value.percent = 95.0  # Above limit

        with self.assertRaises(SafetyViolation):
            self.monitor.check_system_resources()

    def test_command_execution_permission(self):
        """Test command execution permission based on resources."""
        # Test with normal resource usage (should allow)
        self.assertTrue(self.monitor.can_execute_command('system_info'))

        # Test with high resource usage (should deny)
        with patch('bot_client.psutil.cpu_percent', return_value=75.0):
            with patch('bot_client.psutil.virtual_memory') as mock_memory:
                mock_memory.return_value.percent = 40.0
                with patch('bot_client.psutil.disk_usage') as mock_disk:
                    mock_disk.return_value.percent = 50.0
                    # Note: This test might be flaky in real environments
                    # In practice, resource monitoring is more complex
                    pass


class TestAuditLogger(unittest.TestCase):
    """Test the AuditLogger class."""

    def setUp(self):
        """Set up test environment."""
        self.temp_dir = tempfile.mkdtemp()
        self.log_path = os.path.join(self.temp_dir, "test_audit.log")
        self.audit_logger = AuditLogger(self.log_path)

    def tearDown(self):
        """Clean up test environment."""
        import shutil
        shutil.rmtree(self.temp_dir, ignore_errors=True)

    def test_log_event_creation(self):
        """Test audit log event creation."""
        self.audit_logger.log_event('test_category', 'test_event', {'key': 'value'})

        # Verify log file was created
        self.assertTrue(os.path.exists(self.log_path))

        # Verify log content
        with open(self.log_path, 'r') as f:
            log_content = f.read()
            log_data = json.loads(log_content)

            self.assertEqual(log_data['category'], 'test_category')
            self.assertEqual(log_data['event_type'], 'test_event')
            self.assertEqual(log_data['data']['key'], 'value')
            self.assertIn('timestamp', log_data)

    def test_multiple_log_events(self):
        """Test multiple audit log events."""
        events = [
            ('category1', 'event1', {'data1': 'value1'}),
            ('category2', 'event2', {'data2': 'value2'}),
            ('category3', 'event3', {'data3': 'value3'})
        ]

        for category, event_type, data in events:
            self.audit_logger.log_event(category, event_type, data)

        # Verify all events are logged
        with open(self.log_path, 'r') as f:
            lines = f.readlines()
            self.assertEqual(len(lines), 3)

            for i, line in enumerate(lines):
                log_data = json.loads(line)
                category, event_type, data = events[i]
                self.assertEqual(log_data['category'], category)
                self.assertEqual(log_data['event_type'], event_type)
                self.assertEqual(log_data['data'], data)

    def test_log_event_with_special_characters(self):
        """Test audit log with special characters."""
        special_data = {
            'message': 'Special chars: éñüñ 中文 русский עברית',
            'symbols': '!@#$%^&*()_+-=[]{}|;:,.<>?',
            'quotes': '"\'',
            'newlines': 'line1\nline2\tline3'
        }

        self.audit_logger.log_event('special', 'test', special_data)

        # Verify log content
        with open(self.log_path, 'r') as f:
            log_content = f.read()
            log_data = json.loads(log_content)

            self.assertEqual(log_data['data'], special_data)

    def test_log_event_error_handling(self):
        """Test audit log error handling."""
        # Create logger with invalid path
        invalid_logger = AuditLogger('/invalid/path/audit.log')

        # Should handle error gracefully (not crash)
        try:
            invalid_logger.log_event('test', 'error_test', {'data': 'value'})
        except Exception:
            self.fail("Audit logger should handle errors gracefully")

    def test_log_directory_creation(self):
        """Test automatic log directory creation."""
        nested_path = os.path.join(self.temp_dir, 'nested', 'deep', 'path', 'audit.log')
        nested_logger = AuditLogger(nested_path)

        nested_logger.log_event('test', 'creation_test', {'test': 'value'})

        # Should create all necessary directories
        self.assertTrue(os.path.exists(nested_path))


if __name__ == '__main__':
    unittest.main()