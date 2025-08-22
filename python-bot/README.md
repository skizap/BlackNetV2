











































































































































# BlackNET v2 Python Bot Client

## 🛡️ Educational Botnet Simulation Platform

A comprehensive Python bot client designed for cybersecurity education and research. This implementation includes extensive safety restrictions, secure communication protocols, and educational features to prevent malicious use.

## ⚠️ Educational Purpose Only

**This software is designed exclusively for educational and research purposes in controlled environments. Any use outside of educational contexts is strictly prohibited and may violate applicable laws and regulations.**

## 📋 Table of Contents

- [Features](#-features)
- [Safety Mechanisms](#-safety-mechanisms)
- [Installation](#-installation)
- [Configuration](#-configuration)
- [Usage](#-usage)
- [Educational Features](#-educational-features)
- [Security](#-security)
- [Testing](#-testing)
- [API Reference](#-api-reference)
- [Contributing](#-contributing)
- [Legal Disclaimer](#-legal-disclaimer)

## 🚀 Features

### Core Functionality
- **Secure Communication**: TLS 1.3 encrypted communication with the BlackNET server
- **Command Processing**: Safe command execution with comprehensive validation
- **Real-time Monitoring**: System resource and performance monitoring
- **Audit Logging**: Complete audit trail of all activities
- **Educational Mode**: Enforced educational restrictions and content

### Safety & Security
- **Geographic Restrictions**: Country-based access controls
- **Command Whitelisting**: Only approved educational commands allowed
- **Resource Limits**: CPU, memory, and disk usage restrictions
- **Network Safety**: Controlled network access and monitoring
- **Process Isolation**: Safe execution environment

### Educational Components
- **Interactive Lessons**: Cybersecurity education modules
- **Command Explanations**: Detailed explanations of each command
- **Safety Demonstrations**: Safe demonstrations of security concepts
- **Progress Tracking**: Learning progress and achievement system
- **Ethical Guidelines**: Comprehensive ethical guidelines and best practices

## 🛡️ Safety Mechanisms

### 1. Educational Mode Enforcement
- Mandatory educational mode for all operations
- Cannot be disabled without violating safety checks
- All activities logged for educational review

### 2. Geographic Restrictions
- Restricted countries list prevents access from high-risk regions
- GeoIP-based location validation
- Automatic blocking of unauthorized regions

### 3. Command Restrictions
- Whitelist-based command validation
- Parameter sanitization and validation
- Execution time limits and resource controls
- Safe command execution environment

### 4. Resource Monitoring
- CPU usage limits (default: 10%)
- Memory usage limits (default: 5%)
- Disk usage monitoring and restrictions
- Network connection limits

### 5. Audit Logging
- Complete audit trail of all activities
- Educational context logging
- Safety violation tracking
- Command execution history

## 📦 Installation

### Prerequisites
- Python 3.8 or higher
- pip package manager
- SSL/TLS support
- GeoIP database (optional)

### Automated Installation
```bash
# Clone the repository
git clone https://github.com/your-org/blacknet-v2.git
cd blacknet-v2/python-bot

# Run setup script
python scripts/setup.py
```

### Manual Installation
```bash
# Install dependencies
pip install aiohttp websockets cryptography psutil requests geoip2

# Create configuration
cp config/bot_config.json.example config/bot_config.json

# Edit configuration with your settings
nano config/bot_config.json
```

## ⚙️ Configuration

### Basic Configuration
```json
{
  "server_url": "https://your-server.com:8443",
  "api_key": "your-api-key",
  "educational_mode": true,
  "heartbeat_interval": 30,
  "audit_log_path": "logs/audit.log",
  "log_level": "INFO"
}
```

### Advanced Configuration
```json
{
  "geographic_restrictions": {
    "enabled": true,
    "restricted_countries": ["CN", "RU", "KP", "IR"],
    "allowed_countries": ["US", "CA", "GB", "DE"]
  },
  "command_restrictions": {
    "max_execution_time": 10,
    "max_output_size": 1024,
    "allowed_file_paths": ["/tmp", "/var/tmp", "/home", "/Users"],
    "blocked_commands": ["rm", "del", "format", "fdisk"]
  },
  "security": {
    "ssl_verify": true,
    "certificate_path": "config/certs/server.crt",
    "private_key_path": "config/certs/client.key",
    "encryption_algorithm": "AES-256-GCM"
  },
  "monitoring": {
    "enable_system_monitoring": true,
    "enable_process_monitoring": true,
    "enable_network_monitoring": true,
    "metrics_interval": 60,
    "alert_thresholds": {
      "cpu_usage": 80.0,
      "memory_usage": 85.0,
      "disk_usage": 90.0
    }
  }
}
```

## 🚀 Usage

### Starting the Bot Client
```bash
# Using the startup script
python start_bot.py

# Or directly
python -m src.bot_client
```

### Command Line Options
```bash
python start_bot.py --config /path/to/config.json --log-level DEBUG
```

### Interactive Mode
```python
from src.bot_client import BlackNetBotClient

# Create bot client
bot = BlackNetBotClient("config/bot_config.json")

# Start the bot
await bot.start()

# The bot will run until stopped
try:
    # Keep running
    while True:
        await asyncio.sleep(1)
except KeyboardInterrupt:
    await bot.stop()
```

## 📚 Educational Features

### Interactive Learning
```python
from src.educational_features import InteractiveLearningModule

# Start learning module
learning = InteractiveLearningModule()
result = learning.start_lesson('botnet_basics')

# Complete lessons and track progress
learning.complete_step(0)
progress = learning.get_progress_report()
```

### Educational Content
```python
from src.educational_features import EducationalContentManager

# Get command explanations
edu_manager = EducationalContentManager()
explanation = edu_manager.get_command_explanation('system_info')

# Access safety warnings
warning = edu_manager.get_safety_warning('network_scan')
```

### Safety Demonstrations
```python
from src.educational_features import SafetyDemonstrationManager

# Run safe demonstrations
demo_manager = SafetyDemonstrationManager()
demo = demo_manager.get_demonstration('network_scanning')

# Validate safety before running
safety_check = demo_manager.validate_demonstration_safety('network_scanning')
```

## 🔒 Security

### Authentication & Authorization
- JWT-based authentication with the server
- API key validation
- Session management and rotation
- Role-based access controls

### Data Protection
- End-to-end encryption for all communications
- Secure key management
- Data sanitization and validation
- Audit logging of all activities

### Network Security
- TLS 1.3 encryption
- Certificate validation
- Secure WebSocket connections
- DDoS protection mechanisms

### System Security
- Process isolation
- Resource limits enforcement
- File system access controls
- System integrity monitoring

## 🧪 Testing

### Running Tests
```bash
# Run all tests
python -m pytest tests/

# Run specific test categories
python -m pytest tests/test_safety_mechanisms.py
python -m pytest tests/test_command_execution.py
python -m pytest tests/test_educational_features.py

# Run with coverage
python -m pytest --cov=src --cov-report=html tests/
```

### Test Categories
- **Safety Tests**: Verify all safety mechanisms work correctly
- **Command Tests**: Test command validation and execution
- **Educational Tests**: Verify educational features function properly
- **Security Tests**: Test security protocols and encryption
- **Integration Tests**: End-to-end testing of bot functionality
- **Performance Tests**: Ensure adequate performance under load

## 📖 API Reference

### BlackNetBotClient

#### Methods
- `start()`: Start the bot client
- `stop()`: Stop the bot client safely
- `execute_command(command, params)`: Execute a safe command
- `get_system_status()`: Get current system status
- `get_educational_progress()`: Get learning progress

#### Properties
- `is_running`: Whether the bot is currently running
- `is_educational_mode`: Educational mode status
- `client_id`: Unique client identifier
- `connected`: Connection status to server

### EducationalContentManager

#### Methods
- `get_command_explanation(command)`: Get educational explanation
- `get_safety_warning(action)`: Get safety warning
- `get_lesson_content(topic)`: Get lesson content

### SafetyDemonstrationManager

#### Methods
- `get_demonstration(demo_id)`: Get demonstration scenario
- `validate_demonstration_safety(demo_id)`: Validate safety

## 🤝 Contributing

### Development Guidelines
1. Follow the existing code style and structure
2. Add comprehensive tests for new features
3. Update documentation for any changes
4. Ensure all safety mechanisms remain intact
5. Follow ethical guidelines and best practices

### Code Style
- Use type hints for all function parameters and return values
- Follow PEP 8 style guidelines
- Add comprehensive docstrings
- Use descriptive variable and function names
- Include error handling for all operations

### Testing Requirements
- All new features must include unit tests
- Integration tests for complex functionality
- Safety mechanism tests for security features
- Performance tests for resource-intensive operations

## 📄 Legal Disclaimer

### Educational Use Only
This software is provided for educational and research purposes only. The authors and contributors are not responsible for any misuse of this software.

### Compliance
Users must comply with all applicable laws and regulations in their jurisdiction. This includes but is not limited to:
- Computer Fraud and Abuse Act (CFAA)
- Digital Millennium Copyright Act (DMCA)
- Local cybersecurity laws and regulations
- Institutional policies and guidelines

### Liability
The software is provided "as is" without warranty of any kind. The authors and contributors shall not be liable for any damages arising from the use of this software.

## 📞 Support

### Documentation
- [API Documentation](docs/api.md)
- [Security Guide](docs/security.md)
- [User Manual](docs/user-guide.md)
- [Educational Content](docs/educational/)

### Getting Help
- Create an issue on GitHub
- Check the documentation
- Review the educational content
- Contact your institution's cybersecurity department

## 🔄 Changelog

### Version 2.0.0
- Complete rewrite with comprehensive safety mechanisms
- Educational mode enforcement
- Geographic restrictions
- Command whitelisting
- Audit logging system
- Interactive learning modules
- Security protocol improvements

### Version 1.0.0
- Initial release
- Basic bot functionality
- Limited safety features

## 📜 License

This project is licensed under the MIT License - see the [LICENSE](LICENSE) file for details.

## 🙏 Acknowledgments

- Cybersecurity education community
- Open source security tools and libraries
- Educational institutions and research organizations
- Contributors and maintainers

---

**Built with ❤️ for cybersecurity education and research**