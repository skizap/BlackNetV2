# BlackNET v2 - Modern Botnet Simulation Platform

A secure, educational botnet simulation platform designed for cybersecurity research and training. Built with modern microservices architecture, comprehensive security practices, and educational components.

## 🏗️ Architecture Overview

This project implements a **microservices architecture** with clear separation of concerns:

```
┌─────────────────┐    ┌─────────────────┐    ┌─────────────────┐
│   Frontend UI   │────│     API Gateway │────│   Microservices │
│   (React/Vue)   │    │   (Node.js)     │    │   (Python/Go)   │
└─────────────────┘    └─────────────────┘    └─────────────────┘
         │                       │                       │
         │                       │                       │
    ┌─────────────┐    ┌─────────────────┐    ┌─────────────────┐
    │  Monitoring │    │   Authentication │    │   Database     │
    │  (ELK Stack)│    │     (JWT/OAuth) │    │  (PostgreSQL)  │
    └─────────────┘    └─────────────────┘    └─────────────────┘
```

## 📁 Directory Structure

```
blacknet-v2/
├── 📦 docker/                          # Docker configurations
│   ├── api-gateway/                    # API Gateway container
│   ├── frontend/                       # Frontend container
│   ├── malware-generator/              # Malware generator container
│   ├── database/                       # Database container
│   └── monitoring/                     # Monitoring stack
├── 🔧 infrastructure/                  # Infrastructure as Code
│   ├── terraform/                      # Infrastructure provisioning
│   ├── ansible/                        # Configuration management
│   └── kubernetes/                     # K8s manifests
├── 🔒 services/                        # Microservices
│   ├── api-gateway/                    # API Gateway service
│   │   ├── src/
│   │   ├── tests/
│   │   └── Dockerfile
│   ├── auth-service/                   # Authentication service
│   │   ├── src/
│   │   ├── tests/
│   │   └── Dockerfile
│   ├── client-service/                 # Client management service
│   │   ├── src/
│   │   ├── tests/
│   │   └── Dockerfile
│   ├── command-service/                # Command execution service
│   │   ├── src/
│   │   ├── tests/
│   │   └── Dockerfile
│   ├── malware-generator/              # Malware generation service
│   │   ├── src/
│   │   ├── tests/
│   │   └── Dockerfile
│   └── monitoring-service/             # Monitoring service
│       ├── src/
│       ├── tests/
│       └── Dockerfile
├── 🎨 frontend/                        # Modern frontend application
│   ├── src/
│   ├── public/
│   ├── tests/
│   └── Dockerfile
├── 🗄️ database/                        # Database schemas and migrations
│   ├── migrations/                     # Database migrations
│   ├── seeds/                         # Database seeds
│   └── schemas/                       # Database schemas
├── 🔐 security/                        # Security configurations
│   ├── certificates/                   # SSL certificates
│   ├── keys/                          # Encryption keys
│   └── policies/                       # Security policies
├── 📊 monitoring/                      # Monitoring and logging
│   ├── prometheus/                     # Metrics collection
│   ├── grafana/                        # Visualization
│   ├── elk/                           # Log aggregation
│   └── alerts/                         # Alert configurations
├── 🧪 tests/                           # Testing framework
│   ├── unit/                          # Unit tests
│   ├── integration/                   # Integration tests
│   ├── e2e/                           # End-to-end tests
│   └── security/                      # Security tests
├── 📚 docs/                           # Documentation
│   ├── api/                           # API documentation
│   ├── deployment/                    # Deployment guides
│   ├── security/                      # Security documentation
│   └── user-guides/                   # User manuals
├── 🔄 .github/                        # GitHub configurations
│   ├── workflows/                     # CI/CD pipelines
│   └── ISSUE_TEMPLATE/                # Issue templates
├── 🛠️ scripts/                        # Utility scripts
│   ├── build.sh                       # Build script
│   ├── deploy.sh                      # Deployment script
│   ├── test.sh                        # Test runner
│   └── setup.sh                       # Setup script
├── 📋 .env.example                    # Environment variables template
├── 🐳 docker-compose.yml              # Docker Compose configuration
├── 🏗️ Dockerfile                      # Main Dockerfile
├── 🔒 .gitignore                      # Git ignore rules
├── 📝 LICENSE                         # License file
├── 📖 README.md                       # This file
└── 🛠️ Makefile                        # Build automation
```

## 🚀 Quick Start

### Prerequisites
- Docker & Docker Compose
- Node.js 18+
- Python 3.11+
- PostgreSQL 15+
- Git

### Development Setup

1. **Clone the repository**
   ```bash
   git clone https://github.com/your-org/blacknet-v2.git
   cd blacknet-v2
   ```

2. **Environment Configuration**
   ```bash
   cp .env.example .env
   # Edit .env with your configuration
   ```

3. **Start Development Environment**
   ```bash
   make setup
   make dev
   ```

4. **Run Tests**
   ```bash
   make test
   ```

5. **Build for Production**
   ```bash
   make build
   make deploy
   ```

## 🔧 Services Overview

### 🔐 Authentication Service
- JWT-based authentication
- Multi-factor authentication (MFA)
- Role-based access control (RBAC)
- OAuth 2.0 support

### 🤖 Client Management Service
- Secure client registration
- Real-time client monitoring
- Command queue management
- Client health tracking

### ⚡ Command Execution Service
- Secure command validation
- Execution result tracking
- Command history
- Rate limiting

### 🦠 Malware Generator Service
- Secure malware generation
- Multiple payload types
- Anti-detection features
- Configuration management

### 🌐 API Gateway
- Request routing
- Rate limiting
- Authentication middleware
- Request/response logging

## 🔒 Security Features

### Authentication & Authorization
- JWT tokens with rotation
- Multi-factor authentication
- Role-based permissions
- Session management

### Data Protection
- End-to-end encryption
- Database encryption
- Secure API communication
- Input validation and sanitization

### Infrastructure Security
- Container security scanning
- Network segmentation
- Secrets management
- Regular security updates

## 🧪 Testing Strategy

```bash
# Run all tests
make test

# Run specific test suites
make test-unit        # Unit tests
make test-integration # Integration tests
make test-e2e         # End-to-end tests
make test-security    # Security tests
```

## 📊 Monitoring & Observability

- **Metrics**: Prometheus + Grafana
- **Logging**: ELK Stack (Elasticsearch, Logstash, Kibana)
- **Tracing**: Jaeger
- **Alerts**: Prometheus Alertmanager

## 🚢 Deployment

### Local Development
```bash
docker-compose -f docker-compose.dev.yml up
```

### Production Deployment
```bash
docker-compose -f docker-compose.prod.yml up -d
```

### Kubernetes Deployment
```bash
kubectl apply -f infrastructure/kubernetes/
```

## 📚 API Documentation

API documentation is available at `/api/docs` when running the application.

### Key Endpoints

- `POST /api/auth/login` - User authentication
- `GET /api/clients` - List connected clients
- `POST /api/commands` - Send commands to clients
- `GET /api/generator/malware` - Generate malware payloads

## 🔧 Configuration

### Environment Variables

```env
# Database
DB_HOST=localhost
DB_PORT=5432
DB_NAME=blacknet
DB_USER=blacknet
DB_PASSWORD=secure_password

# JWT
JWT_SECRET=your_jwt_secret
JWT_EXPIRATION=24h

# API
API_PORT=3000
API_HOST=0.0.0.0

# Security
ENCRYPTION_KEY=your_encryption_key
SESSION_TIMEOUT=30m
```

## 🤝 Contributing

1. Fork the repository
2. Create a feature branch
3. Make your changes
4. Add tests for new functionality
5. Submit a pull request

### Development Guidelines

- Follow the existing code style
- Write comprehensive tests
- Update documentation
- Ensure security best practices
- Use conventional commits

## 📋 Educational Components

This platform includes educational features for cybersecurity training:

- **Command Injection Labs**: Safe environment to test command injection
- **Network Analysis**: Tools to analyze botnet communication patterns
- **Malware Analysis**: Safe malware generation and analysis
- **Incident Response**: Simulated attack scenarios

## ⚠️ Legal Disclaimer

This software is designed for **educational and research purposes only**. The authors and contributors are not responsible for any misuse of this software. Users must comply with all applicable laws and regulations.

## 📄 License

This project is licensed under the MIT License - see the [LICENSE](LICENSE) file for details.

## 🆘 Support

- **Documentation**: [docs/](docs/)
- **Issues**: [GitHub Issues](https://github.com/your-org/blacknet-v2/issues)
- **Discussions**: [GitHub Discussions](https://github.com/your-org/blacknet-v2/discussions)

---

**Built with ❤️ for cybersecurity education and research**