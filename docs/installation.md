# BlackNET v2 Installation Guide

## 📋 Prerequisites

### System Requirements

#### Minimum Requirements
- **Operating System**: Ubuntu 20.04 LTS or later, CentOS 8+, or macOS 12+
- **CPU**: 4 cores (8 cores recommended)
- **Memory**: 8GB RAM (16GB recommended)
- **Storage**: 50GB free space (100GB for production)
- **Network**: Stable internet connection

#### Recommended Production Setup
- **Operating System**: Ubuntu 22.04 LTS
- **CPU**: 8+ cores
- **Memory**: 32GB+ RAM
- **Storage**: 200GB+ SSD
- **Network**: 1Gbps connection

### Required Software

#### Core Dependencies
```bash
# Docker and Docker Compose
Docker CE 20.10+
Docker Compose 2.0+

# Node.js (for development)
Node.js 18.17+ LTS
npm 9.0+

# Python (for bot development)
Python 3.11+
pip 23.0+

# Database
PostgreSQL 15+
Redis 7.0+
```

#### Development Tools
```bash
# Version control
git 2.34+

# Build tools
make 4.3+
gcc/g++ (for native extensions)

# Security tools
openssl 3.0+
gnupg 2.2+
```

## 🚀 Quick Start Installation

### Option 1: Docker Compose (Recommended)

#### 1. Clone Repository
```bash
git clone https://github.com/your-org/blacknet-v2.git
cd blacknet-v2
```

#### 2. Environment Configuration
```bash
# Copy environment template
cp .env.example .env

# Edit configuration
nano .env
```

**Required Environment Variables:**
```env
# Database Configuration
DB_HOST=localhost
DB_PORT=5432
DB_NAME=blacknet
DB_USER=blacknet_user
DB_PASSWORD=your_secure_password

# JWT Configuration
JWT_SECRET=your_256_bit_jwt_secret_key
JWT_REFRESH_SECRET=your_256_bit_refresh_secret

# API Configuration
API_HOST=0.0.0.0
API_PORT=3000
API_URL=https://your-domain.com

# Security Configuration
ENCRYPTION_KEY=your_32_character_encryption_key
SESSION_SECRET=your_32_character_session_secret

# Email Configuration (optional)
SMTP_HOST=smtp.gmail.com
SMTP_PORT=587
SMTP_USER=your-email@gmail.com
SMTP_PASS=your-app-password
```

#### 3. Generate Secure Keys
```bash
# Generate JWT secrets
openssl rand -hex 32

# Generate encryption keys
openssl rand -hex 16

# Generate session secrets
openssl rand -base64 32
```

#### 4. Start Services
```bash
# Development mode
make setup-dev
make dev

# Production mode
make setup-prod
make prod
```

#### 5. Verify Installation
```bash
# Check service status
docker-compose ps

# Check API health
curl http://localhost:3000/api/health

# Check database connection
docker-compose exec database pg_isready -h localhost -p 5432
```

### Option 2: Manual Installation

#### 1. Install System Dependencies

**Ubuntu/Debian:**
```bash
# Update system
sudo apt update && sudo apt upgrade -y

# Install Docker
curl -fsSL https://get.docker.com -o get-docker.sh
sudo sh get-docker.sh
sudo usermod -aG docker $USER

# Install Node.js
curl -fsSL https://deb.nodesource.com/setup_18.x | sudo -E bash -
sudo apt-get install -y nodejs

# Install Python
sudo apt install -y python3 python3-pip python3-venv

# Install PostgreSQL
sudo apt install -y postgresql postgresql-contrib

# Install Redis
sudo apt install -y redis-server

# Install additional tools
sudo apt install -y git make curl wget nano
```

**CentOS/RHEL:**
```bash
# Update system
sudo yum update -y

# Install Docker
sudo yum install -y yum-utils
sudo yum-config-manager --add-repo https://download.docker.com/linux/centos/docker-ce.repo
sudo yum install -y docker-ce docker-ce-cli containerd.io

# Install Node.js
curl -fsSL https://rpm.nodesource.com/setup_18.x | sudo bash -
sudo yum install -y nodejs

# Install Python
sudo yum install -y python3 python3-pip

# Install PostgreSQL
sudo yum install -y postgresql-server
sudo postgresql-setup initdb

# Install Redis
sudo yum install -y redis

# Install additional tools
sudo yum install -y git make curl wget nano
```

**macOS:**
```bash
# Install Homebrew
/bin/bash -c "$(curl -fsSL https://raw.githubusercontent.com/Homebrew/install/HEAD/install.sh)"

# Install Docker Desktop
brew install --cask docker

# Install Node.js
brew install node

# Install Python
brew install python3

# Install PostgreSQL
brew install postgresql

# Install Redis
brew install redis

# Install additional tools
brew install git make curl wget
```

#### 2. Database Setup

**PostgreSQL Configuration:**
```bash
# Start PostgreSQL service
sudo systemctl start postgresql  # Linux
brew services start postgresql   # macOS

# Create database and user
sudo -u postgres psql

# In PostgreSQL shell:
CREATE DATABASE blacknet;
CREATE USER blacknet_user WITH ENCRYPTED PASSWORD 'your_secure_password';
GRANT ALL PRIVILEGES ON DATABASE blacknet TO blacknet_user;
ALTER USER blacknet_user CREATEDB;
\q
```

**Database Security:**
```sql
-- Enable required extensions
\c blacknet;
CREATE EXTENSION IF NOT EXISTS "uuid-ossp";
CREATE EXTENSION IF NOT EXISTS "pgcrypto";

-- Set secure permissions
GRANT USAGE ON SCHEMA public TO blacknet_user;
GRANT CREATE ON SCHEMA public TO blacknet_user;
```

#### 3. Redis Setup
```bash
# Start Redis service
sudo systemctl start redis     # Linux
brew services start redis      # macOS

# Configure Redis
sudo nano /etc/redis/redis.conf

# Recommended settings:
maxmemory 256mb
maxmemory-policy allkeys-lru
appendonly yes
requirepass your_redis_password
```

#### 4. Application Setup

**Backend Setup:**
```bash
# Clone repository
git clone https://github.com/your-org/blacknet-v2.git
cd blacknet-v2

# Install dependencies
npm install

# Build application
npm run build

# Setup environment
cp .env.example .env
nano .env  # Configure your settings
```

**Database Migration:**
```bash
# Run migrations
npm run migrate

# Seed initial data (optional)
npm run seed
```

**Start Application:**
```bash
# Development mode
npm run dev

# Production mode
npm run start
```

## 🔧 Advanced Configuration

### SSL/TLS Setup

#### Let's Encrypt (Recommended)
```bash
# Install Certbot
sudo apt install -y certbot

# Generate certificate
sudo certbot certonly --standalone -d your-domain.com

# Configure Nginx
sudo nano /etc/nginx/sites-available/blacknet
```

**Nginx Configuration:**
```nginx
server {
    listen 80;
    server_name your-domain.com;
    return 301 https://$server_name$request_uri;
}

server {
    listen 443 ssl http2;
    server_name your-domain.com;

    ssl_certificate /etc/letsencrypt/live/your-domain.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/your-domain.com/privkey.pem;

    location / {
        proxy_pass http://localhost:3000;
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection 'upgrade';
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_cache_bypass $http_upgrade;
    }
}
```

#### Self-Signed Certificate (Development)
```bash
# Generate self-signed certificate
openssl req -x509 -newkey rsa:4096 -keyout key.pem -out cert.pem -days 365 -nodes

# Configure environment
SSL_CERT_PATH=/path/to/cert.pem
SSL_KEY_PATH=/path/to/key.pem
```

### Firewall Configuration

#### UFW (Ubuntu/Debian)
```bash
# Enable UFW
sudo ufw enable

# Allow required ports
sudo ufw allow 22/tcp    # SSH
sudo ufw allow 80/tcp    # HTTP
sudo ufw allow 443/tcp   # HTTPS
sudo ufw allow 5432/tcp  # PostgreSQL (if external access needed)
sudo ufw allow 6379/tcp  # Redis (if external access needed)

# Allow Docker networks
sudo ufw allow from 172.17.0.0/16

# Check status
sudo ufw status
```

#### Firewalld (CentOS/RHEL)
```bash
# Enable firewalld
sudo systemctl start firewalld
sudo systemctl enable firewalld

# Add services
sudo firewall-cmd --permanent --add-service=ssh
sudo firewall-cmd --permanent --add-service=http
sudo firewall-cmd --permanent --add-service=https

# Add custom ports
sudo firewall-cmd --permanent --add-port=5432/tcp
sudo firewall-cmd --permanent --add-port=6379/tcp

# Reload configuration
sudo firewall-cmd --reload
```

### Security Hardening

#### System Security
```bash
# Disable root login
sudo sed -i 's/PermitRootLogin yes/PermitRootLogin no/' /etc/ssh/sshd_config

# Change SSH port (optional)
sudo sed -i 's/#Port 22/Port 2222/' /etc/ssh/sshd_config

# Disable password authentication
sudo sed -i 's/PasswordAuthentication yes/PasswordAuthentication no/' /etc/ssh/sshd_config

# Restart SSH
sudo systemctl restart sshd
```

#### Application Security
```bash
# Set proper file permissions
sudo chown -R blacknet:blacknet /opt/blacknet-v2
sudo chmod -R 755 /opt/blacknet-v2
sudo chmod 600 /opt/blacknet-v2/.env

# Setup log rotation
sudo nano /etc/logrotate.d/blacknet

# Log rotation configuration:
/var/log/blacknet/*.log {
    daily
    missingok
    rotate 52
    compress
    delaycompress
    notifempty
    create 0644 blacknet blacknet
    postrotate
        systemctl reload blacknet
    endscript
}
```

## 🧪 Testing Installation

### Health Checks

#### API Health Check
```bash
# Basic health check
curl http://localhost:3000/api/health

# Expected response:
{
    "status": "healthy",
    "timestamp": "2024-01-15T10:30:00Z",
    "version": "2.1.0",
    "services": {
        "database": "up",
        "redis": "up",
        "api": "up"
    }
}
```

#### Database Health Check
```bash
# Check PostgreSQL connection
PGPASSWORD=your_password psql -h localhost -U blacknet_user -d blacknet -c "SELECT 1;"

# Check Redis connection
redis-cli -a your_redis_password ping
```

#### Application Tests
```bash
# Run unit tests
npm test

# Run integration tests
npm run test:integration

# Run security tests
npm run test:security
```

### Performance Testing
```bash
# Install Apache Bench
sudo apt install -y apache2-utils

# Basic load test
ab -n 1000 -c 10 http://localhost:3000/api/health

# Advanced testing with Artillery
npm install -g artillery
artillery run test/performance.yml
```

## 🔄 Updates and Maintenance

### Automated Updates
```bash
# Create update script
sudo nano /usr/local/bin/update-blacknet

#!/bin/bash
cd /opt/blacknet-v2
git pull origin main
npm install
npm run build
npm run migrate
systemctl restart blacknet
```

**Setup Cron Job:**
```bash
# Daily updates at 2 AM
sudo crontab -e
0 2 * * * /usr/local/bin/update-blacknet
```

### Backup Strategy

#### Database Backup
```bash
# Create backup script
sudo nano /usr/local/bin/backup-blacknet

#!/bin/bash
BACKUP_DIR="/opt/backups/blacknet"
DATE=$(date +%Y%m%d_%H%M%S)

# Create backup directory
mkdir -p $BACKUP_DIR

# Database backup
PGPASSWORD=your_password pg_dump -h localhost -U blacknet_user blacknet > $BACKUP_DIR/blacknet_$DATE.sql

# Compress backup
gzip $BACKUP_DIR/blacknet_$DATE.sql

# Keep only last 30 days
find $BACKUP_DIR -name "*.gz" -mtime +30 -delete
```

#### Configuration Backup
```bash
# Backup configuration
cp /opt/blacknet-v2/.env /opt/backups/blacknet/.env_$DATE
cp -r /opt/blacknet-v2/config /opt/backups/blacknet/config_$DATE
```

## 🆘 Troubleshooting

### Common Issues

#### Docker Issues
```bash
# Check Docker status
sudo systemctl status docker

# Check disk space
df -h

# Clean up Docker resources
docker system prune -a
docker volume prune
```

#### Database Issues
```bash
# Check PostgreSQL logs
sudo tail -f /var/log/postgresql/postgresql-15-main.log

# Reset database connection
sudo systemctl restart postgresql

# Check database size
PGPASSWORD=your_password psql -h localhost -U blacknet_user -d blacknet -c "SELECT pg_size_pretty(pg_database_size('blacknet'));"
```

#### Application Issues
```bash
# Check application logs
tail -f /opt/blacknet-v2/logs/app.log

# Check system resources
htop
free -h
df -h

# Restart application
sudo systemctl restart blacknet
```

### Getting Help

#### Support Resources
- **Documentation**: [docs.blacknet-v2.org](https://docs.blacknet-v2.org)
- **GitHub Issues**: [github.com/your-org/blacknet-v2/issues](https://github.com/your-org/blacknet-v2/issues)
- **Community Forum**: [community.blacknet-v2.org](https://community.blacknet-v2.org)
- **Email Support**: support@blacknet-v2.org

#### Debug Information
```bash
# System information
uname -a
lsb_release -a
docker --version
node --version
python3 --version

# Application information
cd /opt/blacknet-v2
npm list --depth=0
git log --oneline -5
```

## 📋 Post-Installation Checklist

- [ ] Verify all services are running
- [ ] Test API endpoints
- [ ] Configure SSL/TLS certificates
- [ ] Setup firewall rules
- [ ] Configure log rotation
- [ ] Setup backup strategy
- [ ] Test security features
- [ ] Configure monitoring
- [ ] Update system packages
- [ ] Review security settings

---

**Installation completed successfully!** 🎉

Your BlackNET v2 instance is now ready for educational cybersecurity training. Remember to:

1. **Keep your system updated**
2. **Monitor logs regularly**
3. **Follow security best practices**
4. **Backup your data frequently**
5. **Use the platform responsibly**

For additional help, refer to the [User Guide](user-guide.md) or [API Documentation](api.md).