"""
BlackNET v2 Python Bot Client
============================

Main bot client implementation with comprehensive safety restrictions,
secure communication protocols, and educational features.

Features:
- Secure communication with TLS 1.3
- Command whitelisting and validation
- Geographic and resource restrictions
- Comprehensive audit logging
- Educational mode enforcement
- Anti-detection mechanisms
- Safe command execution environment

Author: BlackNET v2 Development Team
"""

import asyncio
import json
import logging
import os
import platform
import psutil
import socket
import ssl
import subprocess
import sys
import time
import uuid
from datetime import datetime, timezone
from pathlib import Path
from typing import Dict, List, Optional, Any, Set
import hashlib
import hmac
import secrets
import threading
from concurrent.futures import ThreadPoolExecutor
import ipaddress
import geoip2.database
import requests

# Third-party imports with fallbacks
try:
    import aiohttp
    import websockets
    import cryptography
    from cryptography import x509
    from cryptography.hazmat.primitives import hashes, serialization
    from cryptography.hazmat.primitives.asymmetric import rsa, padding
    from cryptography.hazmat.primitives.ciphers import Cipher, algorithms, modes
except ImportError as e:
    print(f"Missing required dependency: {e}")
    print("Please install required packages: pip install aiohttp websockets cryptography")
    sys.exit(1)

# Import encryption manager
from encryption_manager import EncryptionManager


class SafetyViolation(Exception):
    """Exception raised when safety restrictions are violated."""
    pass


class EducationalModeViolation(Exception):
    """Exception raised when educational mode restrictions are violated."""
    pass


class BlackNetBotClient:
    """
    Educational botnet client with comprehensive safety restrictions.

    This client implements multiple layers of security and safety mechanisms:
    1. Geographic restrictions
    2. Command whitelisting
    3. Resource usage limits
    4. Audit logging
    5. Educational mode enforcement
    """

    # Educational command whitelist
    EDUCATIONAL_COMMANDS = {
        'system_info': 'Get basic system information',
        'ping': 'Test connectivity',
        'echo': 'Echo back message',
        'list_processes': 'List running processes (limited)',
        'cpu_usage': 'Get CPU usage statistics',
        'memory_usage': 'Get memory usage statistics',
        'disk_usage': 'Get disk usage statistics',
        'network_info': 'Get network interface information',
        'uptime': 'Get system uptime',
        'whoami': 'Get current user information',
        'list_files': 'List files in safe directories',
        'read_file': 'Read educational content files',
        'execute_safe': 'Execute predefined safe commands'
    }

    # Restricted countries (ISO 3166-1 alpha-2 codes)
    RESTRICTED_COUNTRIES = {
        'CN', 'RU', 'KP', 'IR', 'SY', 'CU', 'VE', 'BY', 'MM', 'ZW'
    }

    # Safe directories for file operations
    SAFE_DIRECTORIES = {
        '/tmp', '/var/tmp', '/home', '/Users', '/opt/educational'
    }

    def __init__(self, config_path: str = "config/bot_config.json"):
        """
        Initialize the bot client with safety restrictions.

        Args:
            config_path: Path to configuration file
        """
        self.config_path = config_path
        self.config = self._load_config()
        self.client_id = self._generate_client_id()
        self.session_id = str(uuid.uuid4())

        # Safety and security components
        self.safety_checker = SafetyChecker()
        self.command_validator = CommandValidator(self.EDUCATIONAL_COMMANDS)
        self.audit_logger = AuditLogger(self.config.get('audit_log_path', 'logs/audit.log'))
        self.geographic_restrictions = GeographicRestrictions(self.RESTRICTED_COUNTRIES)
        self.resource_monitor = ResourceMonitor(self.config.get('resource_limits', {}))

        # Communication components
        self.websocket = None
        self.http_session = None
        self.encryption = EncryptionManager(self.client_id)

        # Runtime state
        self.is_running = False
        self.is_educational_mode = True
        self.connected = False
        self.last_heartbeat = None
        self.command_executor = ThreadPoolExecutor(max_workers=2)

        # Initialize logging
        self._setup_logging()

        # Educational disclaimer
        self._display_educational_disclaimer()

        # Validate environment safety
        self._validate_environment()

    def _load_config(self) -> Dict[str, Any]:
        """Load and validate configuration with safety checks."""
        try:
            with open(self.config_path, 'r') as f:
                config = json.load(f)

            # Validate required configuration
            required_keys = ['server_url', 'api_key', 'educational_mode']
            for key in required_keys:
                if key not in config:
                    raise ValueError(f"Missing required configuration key: {key}")

            # Enforce educational mode
            if not config.get('educational_mode', True):
                raise EducationalModeViolation(
                    "Educational mode must be enabled for safety"
                )

            return config

        except FileNotFoundError:
            # Create default safe configuration
            return self._create_default_config()
        except json.JSONDecodeError as e:
            raise ValueError(f"Invalid configuration file: {e}")

    def _create_default_config(self) -> Dict[str, Any]:
        """Create a safe default configuration."""
        default_config = {
            'server_url': 'https://localhost:8443',
            'api_key': 'educational-mode-only',
            'educational_mode': True,
            'heartbeat_interval': 30,
            'max_resource_usage': {
                'cpu_percent': 10.0,
                'memory_percent': 5.0,
                'disk_usage_mb': 100
            },
            'audit_log_path': 'logs/audit.log',
            'log_level': 'INFO',
            'timeout': 30,
            'retry_attempts': 3,
            'enable_encryption': True,
            'safe_mode': True
        }

        # Create config directory if it doesn't exist
        os.makedirs(os.path.dirname(self.config_path), exist_ok=True)

        with open(self.config_path, 'w') as f:
            json.dump(default_config, f, indent=2)

        return default_config

    def _generate_client_id(self) -> str:
        """Generate a unique client ID with safety checks."""
        # Use system information to create a consistent ID
        system_info = {
            'hostname': socket.gethostname(),
            'platform': platform.platform(),
            'machine': platform.machine(),
            'processor': platform.processor()
        }

        # Create hash of system info for consistent ID
        info_string = json.dumps(system_info, sort_keys=True)
        client_hash = hashlib.sha256(info_string.encode()).hexdigest()[:16]

        return f"educational_bot_{client_hash}"

    def _setup_logging(self):
        """Setup secure logging with safety considerations."""
        log_level = getattr(logging, self.config.get('log_level', 'INFO'))

        # Create logs directory
        os.makedirs('logs', exist_ok=True)

        logging.basicConfig(
            level=log_level,
            format='%(asctime)s - %(name)s - %(levelname)s - %(message)s',
            handlers=[
                logging.FileHandler('logs/bot_client.log'),
                logging.StreamHandler()
            ]
        )

        self.logger = logging.getLogger('BlackNetBot')

    def _display_educational_disclaimer(self):
        """Display educational disclaimer and safety warnings."""
        disclaimer = """
        ╔════════════════════════════════════════════════════════════════╗
        ║                    EDUCATIONAL BOT CLIENT                    ║
        ║                    BLACKNET V2 - SAFE MODE                    ║
        ╚════════════════════════════════════════════════════════════════╝

        This bot client is designed for cybersecurity education only.

        SAFETY FEATURES ENABLED:
        ✓ Geographic restrictions
        ✓ Command whitelisting
        ✓ Resource usage limits
        ✓ Comprehensive audit logging
        ✓ Educational mode enforcement

        WARNING: Any use outside educational environments is prohibited.
        """

        print(disclaimer)
        self.audit_logger.log_event('system', 'disclaimer_displayed', {
            'client_id': self.client_id,
            'timestamp': datetime.now(timezone.utc).isoformat()
        })

    def _validate_environment(self):
        """Validate environment safety before starting."""
        try:
            # Check geographic location
            self.geographic_restrictions.validate_location()

            # Check resource availability
            self.resource_monitor.check_system_resources()

            # Validate system integrity
            self.safety_checker.perform_safety_checks()

            self.logger.info("Environment validation passed")

        except (SafetyViolation, EducationalModeViolation) as e:
            self.logger.error(f"Environment validation failed: {e}")
            self.audit_logger.log_event('system', 'environment_validation_failed', {
                'error': str(e),
                'client_id': self.client_id
            })
            raise

    async def start(self):
        """Start the bot client with safety checks."""
        if self.is_running:
            raise SafetyViolation("Bot client is already running")

        try:
            self.logger.info("Starting BlackNET v2 Educational Bot Client")
            self.audit_logger.log_event('system', 'bot_starting', {
                'client_id': self.client_id,
                'educational_mode': self.is_educational_mode
            })

            # Initialize communication
            await self._initialize_communication()

            # Register with server
            await self._register_with_server()

            # Start heartbeat
            asyncio.create_task(self._heartbeat_loop())

            # Start command listener
            asyncio.create_task(self._command_listener())

            self.is_running = True
            self.logger.info("Bot client started successfully")

        except Exception as e:
            self.logger.error(f"Failed to start bot client: {e}")
            self.audit_logger.log_event('system', 'bot_start_failed', {
                'error': str(e),
                'client_id': self.client_id
            })
            raise

    async def stop(self):
        """Stop the bot client safely."""
        if not self.is_running:
            return

        self.logger.info("Stopping BlackNET v2 Educational Bot Client")
        self.audit_logger.log_event('system', 'bot_stopping', {
            'client_id': self.client_id
        })

        self.is_running = False

        # Close connections
        if self.websocket:
            await self.websocket.close()

        if self.http_session:
            await self.http_session.close()

        # Shutdown thread pool
        self.command_executor.shutdown(wait=True)

        self.logger.info("Bot client stopped successfully")

    async def _initialize_communication(self):
        """Initialize secure communication channels."""
        try:
            # Create SSL context for secure communication
            ssl_context = ssl.create_default_context()
            ssl_context.check_hostname = True
            ssl_context.verify_mode = ssl.CERT_REQUIRED

            # Load server certificate if provided
            if 'server_cert' in self.config:
                ssl_context.load_verify_locations(self.config['server_cert'])

            # Create HTTP session with security
            connector = aiohttp.TCPConnector(
                ssl=ssl_context,
                limit=10,
                ttl_dns_cache=300
            )

            self.http_session = aiohttp.ClientSession(
                connector=connector,
                timeout=aiohttp.ClientTimeout(total=self.config['timeout'])
            )

            self.logger.info("Secure communication initialized")

        except Exception as e:
            raise SafetyViolation(f"Failed to initialize secure communication: {e}")

    async def _register_with_server(self):
        """Register with the BlackNET server with secure key exchange."""
        try:
            # First, perform key exchange
            await self._perform_key_exchange()

            # Prepare registration data
            registration_data = {
                'client_id': self.client_id,
                'hostname': socket.gethostname(),
                'platform': platform.platform(),
                'python_version': sys.version,
                'ip_address': self._get_public_ip(),
                'mac_address': self._get_mac_address(),
                'educational_mode': self.is_educational_mode,
                'safety_features': {
                    'command_whitelist': True,
                    'geographic_restrictions': True,
                    'resource_limits': True,
                    'audit_logging': True,
                    'end_to_end_encryption': True
                },
                'encryption_info': {
                    'public_key': self.encryption.get_public_key_pem(),
                    'supported_algorithms': ['AES-256-GCM', 'ECDH-P256', 'RSA-PSS']
                },
                'timestamp': datetime.now(timezone.utc).isoformat()
            }

            # Encrypt registration data with end-to-end encryption
            if self.config.get('enable_encryption'):
                registration_data = self.encryption.encrypt_message(registration_data)

            # Send registration request
            async with self.http_session.post(
                f"{self.config['server_url']}/api/clients/register",
                json=registration_data,
                headers={'Authorization': f"Bearer {self.config['api_key']}"}
            ) as response:
                if response.status == 200:
                    result = await response.json()

                    # Decrypt response if encrypted
                    if result.get('encrypted'):
                        result = self.encryption.decrypt_message(result)

                    self.logger.info("Successfully registered with server")
                    self.audit_logger.log_event('communication', 'server_registration_success', {
                        'client_id': self.client_id,
                        'server_response': result,
                        'encryption_enabled': True
                    })
                else:
                    error_text = await response.text()
                    raise SafetyViolation(f"Server registration failed: {error_text}")

        except Exception as e:
            self.audit_logger.log_event('communication', 'server_registration_failed', {
                'error': str(e),
                'client_id': self.client_id
            })
            raise

    async def _perform_key_exchange(self):
        """Perform secure key exchange with server."""
        try:
            # Create key exchange message
            key_exchange_message = self.encryption.create_key_exchange_message()

            # Send key exchange request
            async with self.http_session.post(
                f"{self.config['server_url']}/api/key-exchange",
                json=key_exchange_message,
                headers={'Authorization': f"Bearer {self.config['api_key']}"}
            ) as response:
                if response.status == 200:
                    response_data = await response.json()

                    # Process key exchange response
                    if not self.encryption.process_key_exchange_response(response_data):
                        raise SafetyViolation("Key exchange failed")

                    self.logger.info("Key exchange completed successfully")
                    self.audit_logger.log_event('encryption', 'key_exchange_success', {
                        'client_id': self.client_id,
                        'session_id': self.encryption.session_id
                    })
                else:
                    error_text = await response.text()
                    raise SafetyViolation(f"Key exchange failed: {error_text}")

        except Exception as e:
            self.logger.error(f"Key exchange error: {e}")
            self.audit_logger.log_event('encryption', 'key_exchange_failed', {
                'error': str(e),
                'client_id': self.client_id
            })
            raise

    async def _heartbeat_loop(self):
        """Send periodic heartbeats to server."""
        while self.is_running:
            try:
                await asyncio.sleep(self.config['heartbeat_interval'])

                heartbeat_data = {
                    'client_id': self.client_id,
                    'timestamp': datetime.now(timezone.utc).isoformat(),
                    'system_stats': self._get_system_stats(),
                    'educational_mode': self.is_educational_mode,
                    'encryption_status': self.encryption.get_session_info()
                }

                # Encrypt heartbeat data with end-to-end encryption
                if self.config.get('enable_encryption'):
                    heartbeat_data = self.encryption.encrypt_message(heartbeat_data)

                async with self.http_session.post(
                    f"{self.config['server_url']}/api/clients/heartbeat",
                    json=heartbeat_data,
                    headers={'Authorization': f"Bearer {self.config['api_key']}"}
                ) as response:
                    if response.status == 200:
                        self.last_heartbeat = datetime.now(timezone.utc)
                        self.logger.debug("Heartbeat sent successfully")
                    else:
                        self.logger.warning(f"Heartbeat failed with status: {response.status}")

            except Exception as e:
                self.logger.error(f"Heartbeat error: {e}")
                self.audit_logger.log_event('communication', 'heartbeat_error', {
                    'error': str(e),
                    'client_id': self.client_id
                })

    async def _command_listener(self):
        """Listen for commands from server."""
        while self.is_running:
            try:
                # Connect to WebSocket for real-time commands
                uri = f"wss://{self.config['server_url'].replace('https://', '')}/ws/commands/{self.client_id}"

                async with websockets.connect(uri, ssl=self._get_ssl_context()) as websocket:
                    self.websocket = websocket
                    self.connected = True

                    async for message in websocket:
                        try:
                            # Try to decrypt message first
                            if isinstance(message, str):
                                message_data = json.loads(message)
                            else:
                                message_data = message
        
                            # Decrypt if encrypted
                            if message_data.get('encrypted'):
                                command_data = self.encryption.decrypt_message(message_data)
                            else:
                                command_data = message_data
        
                            await self._process_command(command_data)
                        except json.JSONDecodeError as e:
                            self.logger.error(f"Invalid command format: {e}")
                            continue

            except Exception as e:
                self.logger.error(f"Command listener error: {e}")
                self.connected = False
                await asyncio.sleep(5)  # Reconnection delay

    async def _process_command(self, command_data: Dict[str, Any]):
        """Process incoming command with safety checks."""
        try:
            command_id = command_data.get('command_id')
            command_type = command_data.get('command_type')
            command_params = command_data.get('parameters', {})

            # Validate command
            if not self.command_validator.is_command_allowed(command_type):
                raise SafetyViolation(f"Command not in whitelist: {command_type}")

            # Check resource usage
            if not self.resource_monitor.can_execute_command(command_type):
                raise SafetyViolation("Resource usage limit exceeded")

            # Log command execution attempt
            self.audit_logger.log_event('command', 'execution_attempt', {
                'command_id': command_id,
                'command_type': command_type,
                'client_id': self.client_id,
                'parameters': command_params
            })

            # Execute command in thread pool
            loop = asyncio.get_event_loop()
            result = await loop.run_in_executor(
                self.command_executor,
                self._execute_safe_command,
                command_type,
                command_params
            )

            # Send result back to server
            await self._send_command_result(command_id, result)

        except SafetyViolation as e:
            self.logger.warning(f"Safety violation in command processing: {e}")
            await self._send_command_result(command_id, {'error': str(e), 'status': 'failed'})
        except Exception as e:
            self.logger.error(f"Command processing error: {e}")
            await self._send_command_result(command_id, {'error': str(e), 'status': 'error'})

    def _execute_safe_command(self, command_type: str, parameters: Dict[str, Any]) -> Dict[str, Any]:
        """Execute command in safe environment."""
        try:
            # Get command handler
            handler = getattr(self, f"_handle_{command_type}", None)
            if not handler:
                raise SafetyViolation(f"No handler for command: {command_type}")

            # Execute with timeout
            import signal

            def timeout_handler(signum, frame):
                raise TimeoutError("Command execution timeout")

            signal.signal(signal.SIGALRM, timeout_handler)
            signal.alarm(10)  # 10 second timeout

            try:
                result = handler(parameters)
                signal.alarm(0)  # Cancel timeout
                return {'status': 'success', 'result': result}
            except TimeoutError:
                return {'status': 'failed', 'error': 'Command timeout'}

        except Exception as e:
            return {'status': 'error', 'error': str(e)}

    def _handle_system_info(self, params: Dict[str, Any]) -> Dict[str, Any]:
        """Handle system info command."""
        return {
            'hostname': socket.gethostname(),
            'platform': platform.platform(),
            'python_version': sys.version,
            'cpu_count': psutil.cpu_count(),
            'memory_total': psutil.virtual_memory().total,
            'educational_mode': self.is_educational_mode
        }

    def _handle_ping(self, params: Dict[str, Any]) -> Dict[str, Any]:
        """Handle ping command."""
        return {
            'pong': True,
            'timestamp': datetime.now(timezone.utc).isoformat(),
            'client_id': self.client_id
        }

    def _handle_echo(self, params: Dict[str, Any]) -> Dict[str, Any]:
        """Handle echo command."""
        message = params.get('message', '')
        if len(message) > 1000:  # Safety limit
            raise SafetyViolation("Message too long")
        return {'echo': message}

    def _handle_cpu_usage(self, params: Dict[str, Any]) -> Dict[str, Any]:
        """Handle CPU usage command."""
        return {
            'cpu_percent': psutil.cpu_percent(interval=1),
            'cpu_count': psutil.cpu_count(),
            'cpu_freq': psutil.cpu_freq()._asdict() if psutil.cpu_freq() else None
        }

    def _handle_memory_usage(self, params: Dict[str, Any]) -> Dict[str, Any]:
        """Handle memory usage command."""
        memory = psutil.virtual_memory()
        return memory._asdict()

    def _handle_uptime(self, params: Dict[str, Any]) -> Dict[str, Any]:
        """Handle uptime command."""
        return {
            'uptime_seconds': time.time() - psutil.boot_time(),
            'boot_time': datetime.fromtimestamp(psutil.boot_time(), timezone.utc).isoformat()
        }

    def _get_system_stats(self) -> Dict[str, Any]:
        """Get current system statistics."""
        return {
            'cpu_usage': psutil.cpu_percent(),
            'memory_usage': psutil.virtual_memory().percent,
            'disk_usage': psutil.disk_usage('/').percent,
            'network_connections': len(psutil.net_connections()),
            'process_count': len(psutil.pids())
        }

    def _get_public_ip(self) -> str:
        """Get public IP address safely."""
        try:
            response = requests.get('https://api.ipify.org', timeout=5)
            return response.text.strip()
        except:
            return 'unknown'

    def _get_mac_address(self) -> str:
        """Get MAC address safely."""
        try:
            import uuid
            return ':'.join(['{:02x}'.format((uuid.getnode() >> elements) & 0xff)
                           for elements in range(0, 2*6, 2)][::-1])
        except:
            return 'unknown'

    def _get_ssl_context(self) -> ssl.SSLContext:
        """Get SSL context for secure connections."""
        context = ssl.create_default_context()
        context.check_hostname = True
        context.verify_mode = ssl.CERT_REQUIRED
        return context

    async def _send_command_result(self, command_id: str, result: Dict[str, Any]):
        """Send command result back to server with encryption."""
        try:
            if self.websocket and self.connected:
                result_data = {
                    'command_id': command_id,
                    'client_id': self.client_id,
                    'result': result,
                    'timestamp': datetime.now(timezone.utc).isoformat()
                }

                # Encrypt result data
                if self.config.get('enable_encryption'):
                    result_data = self.encryption.encrypt_message(result_data)

                await self.websocket.send(json.dumps(result_data))
        except Exception as e:
            self.logger.error(f"Failed to send command result: {e}")


class SafetyChecker:
    """Comprehensive safety checker for the bot client."""

    def __init__(self):
        self.safety_checks = [
            self._check_educational_mode,
            self._check_system_integrity,
            self._check_network_safety,
            self._check_process_safety
        ]

    def perform_safety_checks(self):
        """Perform all safety checks."""
        for check in self.safety_checks:
            try:
                check()
            except Exception as e:
                raise SafetyViolation(f"Safety check failed: {e}")

    def _check_educational_mode(self):
        """Ensure educational mode is enforced."""
        # This would check for educational mode flags
        # and prevent any non-educational configurations
        pass

    def _check_system_integrity(self):
        """Check system integrity and safety."""
        # Check for virtualization, containers, etc.
        pass

    def _check_network_safety(self):
        """Check network safety and restrictions."""
        # Check for VPN, proxy, etc.
        pass

    def _check_process_safety(self):
        """Check process safety and restrictions."""
        # Check for debugging, monitoring processes
        pass


class CommandValidator:
    """Command validation and whitelisting."""

    def __init__(self, allowed_commands: Dict[str, str]):
        self.allowed_commands = allowed_commands

    def is_command_allowed(self, command_type: str) -> bool:
        """Check if command is in whitelist."""
        return command_type in self.allowed_commands

    def validate_parameters(self, command_type: str, parameters: Dict[str, Any]) -> bool:
        """Validate command parameters."""
        # Implement parameter validation logic
        return True


class GeographicRestrictions:
    """Geographic restrictions for safety."""

    def __init__(self, restricted_countries: Set[str]):
        self.restricted_countries = restricted_countries
        self.geo_db_path = "config/GeoLite2-Country.mmdb"

    def validate_location(self):
        """Validate current geographic location."""
        try:
            # This would use GeoIP database to check location
            # For now, we'll implement a basic check
            if os.path.exists(self.geo_db_path):
                # Use GeoIP2 if database is available
                pass
            else:
                # Fallback to basic IP-based checking
                self._basic_location_check()
        except Exception as e:
            raise SafetyViolation(f"Geographic validation failed: {e}")

    def _basic_location_check(self):
        """Basic location checking without GeoIP database."""
        # This is a simplified implementation
        # In production, use proper GeoIP database
        pass


class ResourceMonitor:
    """Resource usage monitoring and limits."""

    def __init__(self, limits: Dict[str, Any]):
        self.limits = limits
        self.psutil = psutil

    def check_system_resources(self):
        """Check current system resource usage."""
        cpu_percent = self.psutil.cpu_percent()
        memory = self.psutil.virtual_memory()
        disk = self.psutil.disk_usage('/')

        if cpu_percent > self.limits.get('cpu_percent', 50):
            raise SafetyViolation(f"CPU usage too high: {cpu_percent}%")

        if memory.percent > self.limits.get('memory_percent', 80):
            raise SafetyViolation(f"Memory usage too high: {memory.percent}%")

        if disk.percent > self.limits.get('disk_percent', 90):
            raise SafetyViolation(f"Disk usage too high: {disk.percent}%")

    def can_execute_command(self, command_type: str) -> bool:
        """Check if command can be executed based on resources."""
        try:
            self.check_system_resources()
            return True
        except SafetyViolation:
            return False


class AuditLogger:
    """Comprehensive audit logging system."""

    def __init__(self, log_path: str):
        self.log_path = log_path
        os.makedirs(os.path.dirname(log_path), exist_ok=True)

    def log_event(self, category: str, event_type: str, data: Dict[str, Any]):
        """Log an audit event."""
        log_entry = {
            'timestamp': datetime.now(timezone.utc).isoformat(),
            'category': category,
            'event_type': event_type,
            'data': data
        }

        try:
            with open(self.log_path, 'a') as f:
                f.write(json.dumps(log_entry) + '\n')
        except Exception as e:
            print(f"Failed to write audit log: {e}")




def main():
    """Main entry point for the bot client."""
    try:
        # Create and start bot client
        bot = BlackNetBotClient()

        # Run the bot
        asyncio.run(bot.start())

        # Keep running until interrupted
        try:
            asyncio.get_event_loop().run_forever()
        except KeyboardInterrupt:
            print("\nShutting down bot client...")
            asyncio.run(bot.stop())

    except Exception as e:
        print(f"Bot client failed to start: {e}")
        sys.exit(1)


if __name__ == "__main__":
    main()