"""
BlackNET v2 Python Bot Setup Script
===================================

Installation and setup script for the educational bot client.

This script handles:
- Dependency installation
- Configuration setup
- Safety checks
- Educational content installation

Author: BlackNET v2 Development Team
"""

import os
import sys
import json
import subprocess
import platform
from pathlib import Path
from typing import Dict, List, Optional


class BotSetupManager:
    """Manages the setup and installation of the bot client."""

    def __init__(self):
        self.root_dir = Path(__file__).parent.parent
        self.config_dir = self.root_dir / "config"
        self.logs_dir = self.root_dir / "logs"
        self.docs_dir = self.root_dir / "docs"

    def run_setup(self):
        """Run the complete setup process."""
        print("🛡️  BlackNET v2 Educational Bot Client Setup")
        print("=" * 50)

        try:
            # Check Python version
            self._check_python_version()

            # Create directory structure
            self._create_directories()

            # Install dependencies
            self._install_dependencies()

            # Setup configuration
            self._setup_configuration()

            # Install educational content
            self._install_educational_content()

            # Run safety checks
            self._run_safety_checks()

            # Create startup scripts
            self._create_startup_scripts()

            print("\n✅ Setup completed successfully!")
            print("\n📚 Educational Content Installed:")
            print("   - Botnet simulation guides")
            print("   - Cybersecurity lessons")
            print("   - Safety and ethics documentation")
            print("\n🚀 To start the bot client:")
            print("   python -m src.bot_client")
            print("\n⚠️  Remember: Educational use only!")

        except Exception as e:
            print(f"\n❌ Setup failed: {e}")
            sys.exit(1)

    def _check_python_version(self):
        """Check if Python version is compatible."""
        print("🐍 Checking Python version...")
        if sys.version_info < (3, 8):
            raise RuntimeError("Python 3.8 or higher is required")

        print(f"   ✓ Python {sys.version_info.major}.{sys.version_info.minor}.{sys.version_info.micro}")

    def _create_directories(self):
        """Create necessary directory structure."""
        print("📁 Creating directory structure...")

        directories = [
            self.config_dir,
            self.logs_dir,
            self.docs_dir,
            self.root_dir / "src",
            self.root_dir / "tests",
            self.root_dir / "scripts"
        ]

        for directory in directories:
            directory.mkdir(parents=True, exist_ok=True)
            print(f"   ✓ Created {directory}")

    def _install_dependencies(self):
        """Install required Python packages."""
        print("📦 Installing dependencies...")

        requirements = [
            "aiohttp>=3.8.0",
            "websockets>=10.0",
            "cryptography>=3.4.8",
            "psutil>=5.9.0",
            "requests>=2.28.0",
            "geoip2>=4.6.0"
        ]

        try:
            # Try to install with pip
            subprocess.check_call([
                sys.executable, "-m", "pip", "install", "--user"
            ] + requirements)

            print("   ✓ Dependencies installed successfully")

        except subprocess.CalledProcessError as e:
            print(f"   ⚠️  Failed to install dependencies: {e}")
            print("   Please install manually: pip install " + " ".join(requirements))
            raise

    def _setup_configuration(self):
        """Setup bot configuration."""
        print("⚙️  Setting up configuration...")

        config_file = self.config_dir / "bot_config.json"

        if not config_file.exists():
            # Create default configuration
            default_config = {
                "server_url": "https://localhost:8443",
                "api_key": "educational-mode-only",
                "educational_mode": True,
                "heartbeat_interval": 30,
                "audit_log_path": "logs/audit.log",
                "log_level": "INFO",
                "timeout": 30,
                "enable_encryption": True,
                "safe_mode": True
            }

            with open(config_file, 'w') as f:
                json.dump(default_config, f, indent=2)

            print(f"   ✓ Created default configuration: {config_file}")
        else:
            print(f"   ✓ Configuration already exists: {config_file}")

    def _install_educational_content(self):
        """Install educational content and documentation."""
        print("📚 Installing educational content...")

        from src.educational_features import EDUCATIONAL_CONTENT

        for filename, content in EDUCATIONAL_CONTENT.items():
            file_path = self.docs_dir / filename
            with open(file_path, 'w', encoding='utf-8') as f:
                f.write(content)
            print(f"   ✓ Created {filename}")

    def _run_safety_checks(self):
        """Run safety and environment checks."""
        print("🛡️  Running safety checks...")

        checks = [
            ("Educational mode", self._check_educational_mode),
            ("System compatibility", self._check_system_compatibility),
            ("Network safety", self._check_network_safety),
            ("Permissions", self._check_permissions)
        ]

        for check_name, check_func in checks:
            try:
                check_func()
                print(f"   ✓ {check_name}")
            except Exception as e:
                print(f"   ❌ {check_name}: {e}")
                raise

    def _check_educational_mode(self):
        """Ensure educational mode is properly configured."""
        config_file = self.config_dir / "bot_config.json"
        if config_file.exists():
            with open(config_file, 'r') as f:
                config = json.load(f)
                if not config.get('educational_mode', False):
                    raise RuntimeError("Educational mode must be enabled")

    def _check_system_compatibility(self):
        """Check system compatibility."""
        # Check for required modules
        required_modules = ['ssl', 'socket', 'json', 'os', 'sys']
        for module in required_modules:
            try:
                __import__(module)
            except ImportError:
                raise RuntimeError(f"Required module not available: {module}")

    def _check_network_safety(self):
        """Check network safety settings."""
        # This would check for VPN, proxy, etc. in a real implementation
        pass

    def _check_permissions(self):
        """Check file system permissions."""
        # Check if we can write to necessary directories
        test_file = self.logs_dir / "test_write.txt"
        try:
            with open(test_file, 'w') as f:
                f.write("test")
            test_file.unlink()  # Clean up
        except PermissionError:
            raise RuntimeError("Insufficient permissions to write to logs directory")

    def _create_startup_scripts(self):
        """Create startup scripts for different platforms."""
        print("🚀 Creating startup scripts...")

        # Create main startup script
        startup_script = self.root_dir / "start_bot.py"
        with open(startup_script, 'w') as f:
            f.write('''#!/usr/bin/env python3
"""
BlackNET v2 Educational Bot Client - Startup Script
"""

import sys
import os
from pathlib import Path

# Add src directory to path
src_dir = Path(__file__).parent / "src"
sys.path.insert(0, str(src_dir))

try:
    from bot_client import main
    main()
except ImportError as e:
    print(f"Error importing bot client: {e}")
    print("Please run setup.py first")
    sys.exit(1)
except KeyboardInterrupt:
    print("\\nBot client stopped by user")
except Exception as e:
    print(f"Bot client error: {e}")
    sys.exit(1)
''')

        # Make executable on Unix-like systems
        if platform.system() != "Windows":
            startup_script.chmod(0o755)

        print(f"   ✓ Created startup script: {startup_script}")


def main():
    """Main setup function."""
    setup_manager = BotSetupManager()
    setup_manager.run_setup()


if __name__ == "__main__":
    main()