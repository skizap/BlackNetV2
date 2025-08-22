# BlackNET v2 Architecture

## 🏗️ System Architecture

### Overview

BlackNET v2 is built as a **microservices architecture** with the following key principles:

- **Separation of Concerns**: Each service has a single responsibility
- **Security First**: Comprehensive security measures at every layer
- **Scalability**: Horizontal scaling capabilities
- **Observability**: Complete monitoring and logging
- **Educational Focus**: Designed for cybersecurity training

### High-Level Architecture

```mermaid
graph TB
    subgraph "Client Layer"
        C1[Malware Client 1]
        C2[Malware Client 2]
        C3[Malware Client N]
    end

    subgraph "Edge Layer"
        LB[Load Balancer]
        WAF[Web Application Firewall]
        API[API Gateway]
    end

    subgraph "Service Layer"
        AUTH[Authentication Service]
        CLIENT[Client Management Service]
        COMMAND[Command Service]
        MALWARE[Malware Generator Service]
        MONITORING[Monitoring Service]
    end

    subgraph "Data Layer"
        DB[(PostgreSQL Database)]
        REDIS[(Redis Cache)]
        ES[(Elasticsearch)]
    end

    subgraph "Infrastructure"
        DOCKER[Docker Containers]
        K8S[Kubernetes]
        MONITOR[Monitoring Stack]
    end

    C1 --> LB
    C2 --> LB
    C3 --> LB

    LB --> WAF
    WAF --> API

    API --> AUTH
    API --> CLIENT
    API --> COMMAND
    API --> MALWARE

    AUTH --> DB
    CLIENT --> DB
    COMMAND --> DB
    MALWARE --> DB

    ALL --> MONITORING
    MONITORING --> ES
    MONITORING --> REDIS

    DOCKER --> K8S
    K8S --> MONITOR
```

## 🔧 Service Architecture

### 1. API Gateway Service

**Purpose**: Central entry point for all API requests

**Responsibilities**:
- Request routing and load balancing
- Authentication middleware
- Rate limiting and throttling
- Request/response logging
- CORS handling
- API versioning

**Technology Stack**:
- Node.js/Express
- JWT validation
- Redis for rate limiting
- Winston for logging

### 2. Authentication Service

**Purpose**: Handle user authentication and authorization

**Responsibilities**:
- User registration and login
- JWT token generation and validation
- Multi-factor authentication (MFA)
- Role-based access control (RBAC)
- Password policies and validation
- Session management

**Security Features**:
- Argon2id password hashing
- JWT with RS256 signing
- TOTP for 2FA
- Session timeout handling
- Account lockout protection

### 3. Client Management Service

**Purpose**: Manage botnet clients and their lifecycle

**Responsibilities**:
- Client registration and authentication
- Client health monitoring
- Client metadata management
- Client grouping and tagging
- Real-time client statistics

**Features**:
- Secure client registration
- Heartbeat monitoring
- Client fingerprinting
- Geographic mapping
- Performance metrics

### 4. Command Service

**Purpose**: Handle command execution and management

**Responsibilities**:
- Command validation and sanitization
- Command queue management
- Execution result tracking
- Command history and audit logs
- Rate limiting per client

**Security Features**:
- Command whitelist validation
- Input sanitization
- Execution timeout controls
- Result encryption
- Audit logging

### 5. Malware Generator Service

**Purpose**: Generate educational malware payloads

**Responsibilities**:
- Payload generation with configuration
- Anti-detection features
- Multiple payload formats
- Configuration management
- Payload testing and validation

**Security Features**:
- Secure payload generation
- Configuration encryption
- Access control
- Audit trails

### 6. Monitoring Service

**Purpose**: System monitoring and alerting

**Responsibilities**:
- Metrics collection
- Log aggregation
- Alert generation
- Health checks
- Performance monitoring

## 🗄️ Database Architecture

### PostgreSQL Schema Design

```sql
-- Core Tables
CREATE TABLE users (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    username VARCHAR(255) UNIQUE NOT NULL,
    email VARCHAR(255) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role VARCHAR(50) NOT NULL DEFAULT 'user',
    is_active BOOLEAN DEFAULT true,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE clients (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    client_id VARCHAR(255) UNIQUE NOT NULL,
    ip_address INET NOT NULL,
    hostname VARCHAR(255),
    operating_system VARCHAR(255),
    country_code VARCHAR(5),
    status VARCHAR(50) DEFAULT 'offline',
    last_seen TIMESTAMP,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE commands (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    client_id UUID REFERENCES clients(id),
    command_type VARCHAR(100) NOT NULL,
    command_data JSONB,
    status VARCHAR(50) DEFAULT 'pending',
    result TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    executed_at TIMESTAMP
);

CREATE TABLE sessions (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    user_id UUID REFERENCES users(id),
    token_hash VARCHAR(255) NOT NULL,
    expires_at TIMESTAMP NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
```

### Redis Cache Strategy

```javascript
// Cache Keys Structure
const CACHE_KEYS = {
  user: (id) => `user:${id}`,
  client: (id) => `client:${id}`,
  commands: (clientId) => `commands:${clientId}`,
  session: (token) => `session:${token}`,
  rateLimit: (identifier) => `ratelimit:${identifier}`
};

// Cache TTL Settings
const CACHE_TTL = {
  user: 3600,        // 1 hour
  client: 300,       // 5 minutes
  commands: 60,      // 1 minute
  session: 86400     // 24 hours
};
```

## 🔒 Security Architecture

### Authentication Flow

```mermaid
sequenceDiagram
    participant U as User
    participant API as API Gateway
    participant A as Auth Service
    participant DB as Database

    U->>API: POST /auth/login
    API->>A: Validate credentials
    A->>DB: Check user credentials
    DB-->>A: User data
    A->>A: Generate JWT token
    A-->>API: JWT token
    API-->>U: JWT token + refresh token

    U->>API: GET /api/clients (with JWT)
    API->>A: Validate JWT
    A-->>API: Valid user
    API->>API: Route to service
```

### Security Layers

1. **Network Security**
   - TLS 1.3 encryption
   - Web Application Firewall (WAF)
   - DDoS protection
   - Network segmentation

2. **Application Security**
   - Input validation and sanitization
   - CSRF protection
   - XSS prevention
   - SQL injection prevention
   - Rate limiting

3. **Data Security**
   - Database encryption at rest
   - Data encryption in transit
   - Secure key management
   - Audit logging

4. **Infrastructure Security**
   - Container security scanning
   - Vulnerability management
   - Access control
   - Regular security updates

### Encryption Strategy

```javascript
// Data Encryption Implementation
const crypto = require('crypto');

class EncryptionService {
  constructor() {
    this.algorithm = 'aes-256-gcm';
    this.key = process.env.ENCRYPTION_KEY;
  }

  encrypt(text) {
    const iv = crypto.randomBytes(16);
    const cipher = crypto.createCipher(this.algorithm, this.key);
    cipher.setIV(iv);

    let encrypted = cipher.update(text, 'utf8', 'hex');
    encrypted += cipher.final('hex');

    const tag = cipher.getAuthTag();

    return {
      iv: iv.toString('hex'),
      encryptedData: encrypted,
      tag: tag.toString('hex')
    };
  }

  decrypt(encrypted) {
    const decipher = crypto.createDecipher(this.algorithm, this.key);
    decipher.setIV(Buffer.from(encrypted.iv, 'hex'));
    decipher.setAuthTag(Buffer.from(encrypted.tag, 'hex'));

    let decrypted = decipher.update(encrypted.encryptedData, 'hex', 'utf8');
    decrypted += decipher.final('utf8');

    return decrypted;
  }
}
```

## 📊 Monitoring Architecture

### ELK Stack Integration

```javascript
// Winston Logger Configuration
const winston = require('winston');
require('winston-elasticsearch');

const logger = winston.createLogger({
  level: 'info',
  format: winston.format.combine(
    winston.format.timestamp(),
    winston.format.errors({ stack: true }),
    winston.format.json()
  ),
  defaultMeta: { service: 'blacknet-api' },
  transports: [
    new winston.transports.File({ filename: 'error.log', level: 'error' }),
    new winston.transports.File({ filename: 'combined.log' }),
    new winston.transports.Elasticsearch({
      level: 'info',
      indexPrefix: 'blacknet-logs',
      clientOpts: {
        node: process.env.ELASTICSEARCH_URL,
        auth: {
          username: process.env.ELASTICSEARCH_USER,
          password: process.env.ELASTICSEARCH_PASSWORD
        }
      }
    })
  ]
});
```

### Prometheus Metrics

```javascript
// Prometheus Metrics Setup
const prometheus = require('prom-client');

// Create Registry
const register = new prometheus.Registry();

// Add default metrics
prometheus.collectDefaultMetrics({ register });

// Custom metrics
const httpRequestsTotal = new prometheus.Counter({
  name: 'http_requests_total',
  help: 'Total number of HTTP requests',
  labelNames: ['method', 'route', 'status_code'],
  registers: [register]
});

const commandExecutionTime = new prometheus.Histogram({
  name: 'command_execution_duration_seconds',
  help: 'Duration of command execution',
  labelNames: ['command_type'],
  registers: [register]
});
```

## 🚢 Deployment Architecture

### Docker Container Strategy

```dockerfile
# Multi-stage Dockerfile Example
FROM node:18-alpine AS base

# Dependencies stage
FROM base AS deps
WORKDIR /app
COPY package*.json ./
RUN npm ci --only=production

# Build stage
FROM base AS build
WORKDIR /app
COPY --from=deps /app/node_modules ./node_modules
COPY . .
RUN npm run build

# Production stage
FROM base AS production
WORKDIR /app
COPY --from=build /app/dist ./dist
COPY --from=deps /app/node_modules ./node_modules

# Security hardening
RUN addgroup -g 1001 -S nodejs
RUN adduser -S nextjs -u 1001
USER nextjs

EXPOSE 3000
CMD ["npm", "start"]
```

### Kubernetes Deployment

```yaml
apiVersion: apps/v1
kind: Deployment
metadata:
  name: blacknet-api
spec:
  replicas: 3
  selector:
    matchLabels:
      app: blacknet-api
  template:
    metadata:
      labels:
        app: blacknet-api
    spec:
      containers:
      - name: api
        image: blacknet/api:latest
        ports:
        - containerPort: 3000
        env:
        - name: DATABASE_URL
          valueFrom:
            secretKeyRef:
              name: blacknet-secrets
              key: database-url
        resources:
          requests:
            memory: "128Mi"
            cpu: "100m"
          limits:
            memory: "512Mi"
            cpu: "500m"
        securityContext:
          runAsNonRoot: true
          runAsUser: 1001
```

## 🔄 CI/CD Pipeline

### GitHub Actions Workflow

```yaml
name: CI/CD Pipeline

on:
  push:
    branches: [ main, develop ]
  pull_request:
    branches: [ main ]

jobs:
  test:
    runs-on: ubuntu-latest
    steps:
    - uses: actions/checkout@v3
    - name: Setup Node.js
      uses: actions/setup-node@v3
      with:
        node-version: '18'
    - name: Install dependencies
      run: npm ci
    - name: Run tests
      run: npm test
    - name: Run security scan
      run: npm run security-test

  build:
    needs: test
    runs-on: ubuntu-latest
    steps:
    - name: Build Docker images
      run: |
        docker build -t blacknet/api ./services/api-gateway
        docker build -t blacknet/frontend ./frontend
    - name: Push to registry
      run: |
        docker push blacknet/api
        docker push blacknet/frontend

  deploy:
    needs: build
    runs-on: ubuntu-latest
    steps:
    - name: Deploy to Kubernetes
      run: |
        kubectl apply -f k8s/
        kubectl rollout status deployment/blacknet-api
```

## 📈 Scalability Considerations

### Horizontal Scaling Strategy

1. **API Gateway**: Load balancer with multiple instances
2. **Microservices**: Auto-scaling based on CPU/memory usage
3. **Database**: Read replicas for read-heavy operations
4. **Cache**: Redis cluster for high availability

### Performance Optimization

1. **Caching Strategy**:
   - Redis for session storage
   - In-memory cache for frequently accessed data
   - CDN for static assets

2. **Database Optimization**:
   - Connection pooling
   - Query optimization
   - Indexing strategy
   - Partitioning for large tables

3. **Network Optimization**:
   - HTTP/2 support
   - Gzip compression
   - CDN integration

This architecture provides a secure, scalable, and maintainable foundation for the BlackNET v2 platform while ensuring educational value and research capabilities.