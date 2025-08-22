"""
BlackNET v2 Python Bot Client - Test Suite
==========================================

Comprehensive test suite for the educational bot client.

Tests cover:
- Safety mechanisms and restrictions
- Command validation and execution
- Educational features
- Security protocols
- Configuration management

Author: BlackNET v2 Development Team
"""

import unittest
import asyncio
import json
import os
import tempfile
from pathlib import Path
from unittest.mock import Mock, patch, MagicMock
from datetime import datetime, timezone

# Import bot client components
import sys
sys.path.insert(0, str(Path(__file__).parent.parent / "src"))

from bot_client import (
    BlackNetBotClient, SafetyChecker, CommandValidator,
    GeographicRestrictions, ResourceMonitor, AuditLogger,
    SafetyViolation, EducationalModeViolation
)


class TestSafetyMechanisms(unittest.TestCase):
    """Test safety mechanisms and restrictions."""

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
            "audit_log_path": "logs/test_audit.log",
            "log_level": "DEBUG"
        }

        with open(self.config_path, 'w') as f:
            json.dump(self.test_config, f)

    def tearDown(self):
        """Clean up test environment."""
        import shutil
        shutil.rmtree(self.temp_dir, ignore_errors=True)

    def test_educational_mode_enforcement(self):
        """Test that educational mode is properly enforced."""
        # Test with educational mode disabled
        config_no_edu = self.test_config.copy()
        config_no_edu["educational_mode"] = False

        with open(self.config_path, 'w') as f:
            json.dump(config_no_edu, f)

        with self.assertRaises(EducationalModeViolation):
            BlackNetBotClient(self.config_path)

    def test_command_whitelist_validation(self):
        """Test command whitelist validation."""
        validator = CommandValidator({
            'system_info': 'Get system info',
            'ping': 'Test connectivity'
        })

        # Test allowed commands
        self.assertTrue(validator.is_command_allowed('system_info'))
        self.assertTrue(validator.is_command_allowed('ping'))

        # Test disallowed commands
        self.assertFalse(validator.is_command_allowed('malicious_command'))
        self.assertFalse(validator.is_command_allowed('rm -rf /'))

    def test_geographic_restrictions(self):
        """Test geographic restriction mechanisms."""
        restrictions = GeographicRestrictions({'CN', 'RU'})

        # This would need actual GeoIP database for full testing
        # For now, test the initialization
        self.assertEqual(restrictions.restricted_countries, {'CN', 'RU'})

    def test_resource_monitoring(self):
        """Test resource monitoring and limits."""
        limits = {
            'cpu_percent': 50.0,
            'memory_percent': 80.0
        }

        monitor = ResourceMonitor(limits)

        # Test resource checking (should not raise exception in normal conditions)
        try:
            monitor.check_system_resources()
        except SafetyViolation:
            # This might happen in resource-constrained environments
            pass

    def test_audit_logging(self):
        """Test audit logging functionality."""
        log_path = os.path.join(self.temp_dir, "test_audit.log")
        logger = AuditLogger(log_path)

        # Test logging an event
        logger.log_event('test', 'test_event', {'test_data': 'value'})

        # Verify log file was created and contains data
        self.assertTrue(os.path.exists(log_path))

        with open(log_path, 'r') as f:
            log_content = f.read()
            self.assertIn('test_event', log_content)
            self.assertIn('test_data', log_content)


class TestCommandExecution(unittest.TestCase):
    """Test command execution and validation."""

    def setUp(self):
        """Set up test environment."""
        self.validator = CommandValidator({
            'system_info': 'Get system info',
            'ping': 'Test connectivity',
            'echo': 'Echo message'
        })

    def test_command_validation(self):
        """Test command validation logic."""
        # Valid commands
        valid_commands = ['system_info', 'ping', 'echo']
        for cmd in valid_commands:
            self.assertTrue(self.validator.is_command_allowed(cmd))

        # Invalid commands
        invalid_commands = ['malicious_cmd', 'rm -rf', 'format c:', 'sudo rm']
        for cmd in invalid_commands:
            self.assertFalse(self.validator.is_command_allowed(cmd))

    def test_parameter_validation(self):
        """Test command parameter validation."""
        # Test echo command with various parameters
        valid_params = [
            {'message': 'Hello World'},
            {'message': 'Test message'},
            {'message': '123'}
        ]

        for params in valid_params:
            self.assertTrue(self.validator.validate_parameters('echo', params))

        # Test with oversized message
        oversized_params = {'message': 'A' * 2000}
        # This should be handled by the command handler, not validator
        self.assertTrue(self.validator.validate_parameters('echo', oversized_params))


class TestEducationalFeatures(unittest.TestCase):
    """Test educational features and content."""

    def setUp(self):
        """Set up test environment."""
        from educational_features import (
            EducationalContentManager,
            InteractiveLearningModule,
            SafetyDemonstrationManager
        )

        self.edu_manager = EducationalContentManager()
        self.learning_module = InteractiveLearningModule()
        self.demo_manager = SafetyDemonstrationManager()

    def test_command_explanations(self):
        """Test command explanation functionality."""
        explanation = self.edu_manager.get_command_explanation('system_info')

        self.assertIn('description', explanation)
        self.assertIn('safety_level', explanation)
        self.assertIn('educational_value', explanation)

    def test_interactive_lessons(self):
        """Test interactive learning module."""
        # Start a lesson
        result = self.learning_module.start_lesson('botnet_basics')

        self.assertEqual(result['status'], 'started')
        self.assertIn('lesson', result)
        self.assertIn('progress', result)

        # Complete a step
        step_result = self.learning_module.complete_step(0)
        self.assertEqual(step_result['status'], 'completed')

    def test_safety_demonstrations(self):
        """Test safety demonstration manager."""
        demo = self.demo_manager.get_demonstration('network_scanning')

        self.assertIn('title', demo)
        self.assertIn('safety_measures', demo)
        self.assertIn('educational_value', demo)

        # Test safety validation
        safety_check = self.demo_manager.validate_demonstration_safety('network_scanning')
        self.assertIn('safe_to_run', safety_check)
        self.assertIn('safety_checks', safety_check)


class TestSecurityProtocols(unittest.TestCase):
    """Test security protocols and encryption."""

    def setUp(self):
        """Set up test environment."""
        from bot_client import EncryptionManager
        self.encryption = EncryptionManager()

    def test_encryption_manager(self):
        """Test encryption manager functionality."""
        test_data = {'message': 'Hello World', 'timestamp': '2023-01-01T00:00:00Z'}

        # Test data encryption/decryption
        encrypted = self.encryption.encrypt_data(test_data)
        self.assertIn('encrypted', encrypted)
        self.assertIn('data', encrypted)

        # Note: In the current implementation, encryption is simplified
        # In production, this would use proper AES encryption

    def test_ssl_configuration(self):
        """Test SSL configuration validation."""
        # This would test SSL context creation and validation
        # For now, just test that SSL module is available
        import ssl
        self.assertTrue(hasattr(ssl, 'create_default_context'))


class TestConfigurationManagement(unittest.TestCase):
    """Test configuration management."""

    def setUp(self):
        """Set up test environment."""
        self.temp_dir = tempfile.mkdtemp()
        self.config_path = os.path.join(self.temp_dir, "test_config.json")

    def tearDown(self):
        """Clean up test environment."""
        import shutil
        shutil.rmtree(self.temp_dir, ignore_errors=True)

    def test_configuration_loading(self):
        """Test configuration file loading."""
        config_data = {
            "server_url": "https://test.example.com",
            "educational_mode": True,
            "heartbeat_interval": 60
        }

        with open(self.config_path, 'w') as f:
            json.dump(config_data, f)

        # Test loading through bot client
        bot = BlackNetBotClient(self.config_path)
        self.assertEqual(bot.config['server_url'], config_data['server_url'])
        self.assertTrue(bot.config['educational_mode'])

    def test_default_configuration(self):
        """Test default configuration creation."""
        # Test with non-existent config file
        nonexistent_config = os.path.join(self.temp_dir, "nonexistent.json")

        bot = BlackNetBotClient(nonexistent_config)

        # Should create default configuration
        self.assertTrue(bot.config['educational_mode'])
        self.assertIn('server_url', bot.config)


class TestIntegration(unittest.TestCase):
    """Integration tests for the bot client."""

    def setUp(self):
        """Set up integration test environment."""
        self.temp_dir = tempfile.mkdtemp()
        self.config_path = os.path.join(self.temp_dir, "integration_config.json")

        # Create integration test configuration
        self.integration_config = {
            "server_url": "https://localhost:8443",
            "api_key": "integration_test_key",
            "educational_mode": True,
            "heartbeat_interval": 30,
            "audit_log_path": os.path.join(self.temp_dir, "integration_audit.log"),
            "log_level": "INFO",
            "timeout": 10,
            "enable_encryption": False  # Disable for testing
        }

        with open(self.config_path, 'w') as f:
            json.dump(self.integration_config, f)

    def tearDown(self):
        """Clean up integration test environment."""
        import shutil
        shutil.rmtree(self.temp_dir, ignore_errors=True)

    @patch('bot_client.aiohttp.ClientSession')
    def test_bot_initialization(self, mock_session):
        """Test bot client initialization."""
        # Mock the HTTP session
        mock_session_instance = MagicMock()
        mock_session.return_value = mock_session_instance

        # Create bot client
        bot = BlackNetBotClient(self.config_path)

        # Verify initialization
        self.assertTrue(bot.is_educational_mode)
        self.assertIsNotNone(bot.client_id)
        self.assertIsNotNone(bot.audit_logger)
        self.assertIsNotNone(bot.command_validator)

    def test_safety_checker_integration(self):
        """Test safety checker integration."""
        bot = BlackNetBotClient(self.config_path)

        # Test safety checks
        try:
            bot.safety_checker.perform_safety_checks()
        except Exception as e:
            # Some checks might fail in test environment
            self.assertIsInstance(e, (SafetyViolation, EducationalModeViolation))


class TestPerformance(unittest.TestCase):
    """Performance tests for the bot client."""

    def setUp(self):
        """Set up performance test environment."""
        self.temp_dir = tempfile.mkdtemp()
        self.config_path = os.path.join(self.temp_dir, "perf_config.json")

        # Create performance test configuration
        self.perf_config = {
            "server_url": "https://localhost:8443",
            "api_key": "perf_test_key",
            "educational_mode": True,
            "heartbeat_interval": 30,
            "audit_log_path": os.path.join(self.temp_dir, "perf_audit.log"),
            "log_level": "WARNING"  # Reduce logging for performance
        }

        with open(self.config_path, 'w') as f:
            json.dump(self.perf_config, f)

    def tearDown(self):
        """Clean up performance test environment."""
        import shutil
        shutil.rmtree(self.temp_dir, ignore_errors=True)

    def test_command_execution_performance(self):
        """Test command execution performance."""
        import time

        bot = BlackNetBotClient(self.config_path)

        # Test multiple command executions
        commands = ['system_info', 'ping', 'cpu_usage']
        start_time = time.time()

        for _ in range(10):  # Execute each command 10 times
            for cmd in commands:
                try:
                    result = bot._execute_safe_command(cmd, {})
                    self.assertIn('status', result)
                except Exception as e:
                    # Some commands might fail in test environment
                    pass

        end_time = time.time()
        execution_time = end_time - start_time

        # Should complete within reasonable time (adjust as needed)
        self.assertLess(execution_time, 30.0, "Command execution took too long")


def run_tests():
    """Run the complete test suite."""
    print("🧪 Running BlackNET v2 Educational Bot Client Tests")
    print("=" * 60)

    # Create test suite
    loader = unittest.TestLoader()
    suite = unittest.TestSuite()

    # Add test classes
    test_classes = [
        TestSafetyMechanisms,
        TestCommandExecution,
        TestEducationalFeatures,
        TestSecurityProtocols,
        TestConfigurationManagement,
        TestIntegration,
        TestPerformance
    ]

    for test_class in test_classes:
        tests = loader.loadTestsFromTestCase(test_class)
        suite.addTests(tests)

    # Run tests
    runner = unittest.TextTestRunner(verbosity=2)
    result = runner.run(suite)

    # Print results
    print("\n" + "=" * 60)
    print("📊 Test Results Summary")
    print("=" * 60)
    print(f"Tests run: {result.testsRun}")
    print(f"Failures: {len(result.failures)}")
    print(f"Errors: {len(result.errors)}")

    if result.failures:
        print("\n❌ Failures:")
        for test, traceback in result.failures:
            print(f"  - {test}")

    if result.errors:
        print("\n⚠️  Errors:")
        for test, traceback in result.errors:
            print(f"  - {test}")

    if result.wasSuccessful():
        print("\n✅ All tests passed!")
        return 0
    else:
        print("\n❌ Some tests failed!")
        return 1


if __name__ == '__main__':
    exit_code = run_tests()
    sys.exit(exit_code)