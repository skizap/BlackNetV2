# BlackNET v2 Deployment Guide

## 📋 Overview

This guide covers the complete deployment strategy for BlackNET v2, including containerization, orchestration, CI/CD pipelines, and infrastructure as code. The deployment is designed for security, scalability, and high availability.

## 🐳 Containerization Strategy

### Docker Configuration

#### Base Images
```dockerfile
# Multi-stage build for security and size optimization
FROM python:3.11-slim AS base

# Security hardening
RUN apt-get update && apt-get install -y \
    curl \
    gnupg \
    lsb-release \
    && rm -rf /var/lib/apt/lists/*

# Create non-root user
RUN groupadd -r blacknet && useradd -r -g blacknet blacknet

# Set working directory
WORKDIR /app

# Copy requirements first for better caching
COPY requirements.txt .
RUN pip install --no-cache-dir -r requirements.txt

# Production stage
FROM base AS production

COPY --chown=blacknet:blacknet . .
USER blacknet

EXPOSE 8000
CMD ["uvicorn", "main:app", "--host", "0.0.0.0", "--port", "8000"]
```

#### Service-Specific Dockerfiles

**API Gateway Dockerfile:**
```dockerfile
FROM node:18-alpine AS base

RUN apk add --no-cache python3 make g++
WORKDIR /app

COPY package*.json ./
RUN npm ci --only=production

FROM base AS production

COPY --chown=node:node . .
USER node

EXPOSE 3000
CMD ["node", "server.js"]
```

**Database Dockerfile:**
```dockerfile
FROM postgres:15-alpine

# Security hardening
RUN apk add --no-cache \
    pgtune \
    && rm -rf /var/lib/apt/lists/*

# Copy initialization scripts
COPY init.sql /docker-entrypoint-initdb.d/

# Set secure defaults
ENV POSTGRES_DB=blacknet
ENV POSTGRES_USER=blacknet
ENV POSTGRES_PASSWORD_FILE=/run/secrets/postgres_password
ENV POSTGRES_INITDB_ARGS="--auth-host=scram-sha-256 --auth-local=scram-sha-256"

EXPOSE 5432
```

### Docker Compose for Development
```yaml
version: '3.8'

services:
  api:
    build:
      context: ./services/api
      dockerfile: Dockerfile.dev
    ports:
      - "8000:8000"
    environment:
      - DATABASE_URL=postgresql://blacknet:password@db:5432/blacknet
      - REDIS_URL=redis://redis:6379
    depends_on:
      - db
      - redis
    volumes:
      - ./services/api:/app
      - /app/node_modules

  db:
    image: postgres:15-alpine
    environment:
      POSTGRES_DB: blacknet
      POSTGRES_USER: blacknet
      POSTGRES_PASSWORD: password
    ports:
      - "5432:5432"
    volumes:
      - postgres_data:/var/lib/postgresql/data

  redis:
    image: redis:7-alpine
    ports:
      - "6379:6379"
    command: redis-server --appendonly yes
    volumes:
      - redis_data:/data

  frontend:
    build:
      context: ./frontend
      dockerfile: Dockerfile.dev
    ports:
      - "3000:3000"
    volumes:
      - ./frontend:/app
      - /app/node_modules

volumes:
  postgres_data:
  redis_data:
```

## ☸️ Kubernetes Deployment

### Namespace Structure
```yaml
apiVersion: v1
kind: Namespace
metadata:
  name: blacknet-v2
  labels:
    name: blacknet-v2
    environment: production
```

### Secrets Management
```yaml
apiVersion: v1
kind: Secret
metadata:
  name: blacknet-secrets
  namespace: blacknet-v2
type: Opaque
data:
  # Base64 encoded secrets
  database-password: <base64_encoded>
  jwt-secret: <base64_encoded>
  redis-password: <base64_encoded>
  api-keys: <base64_encoded>
```

### ConfigMaps
```yaml
apiVersion: v1
kind: ConfigMap
metadata:
  name: blacknet-config
  namespace: blacknet-v2
data:
  DATABASE_HOST: "blacknet-postgres"
  DATABASE_PORT: "5432"
  DATABASE_NAME: "blacknet"
  REDIS_HOST: "blacknet-redis"
  REDIS_PORT: "6379"
  API_PORT: "8000"
  LOG_LEVEL: "INFO"
  ENVIRONMENT: "production"
```

### Database Deployment
```yaml
apiVersion: apps/v1
kind: StatefulSet
metadata:
  name: blacknet-postgres
  namespace: blacknet-v2
spec:
  serviceName: blacknet-postgres
  replicas: 1
  selector:
    matchLabels:
      app: blacknet-postgres
  template:
    metadata:
      labels:
        app: blacknet-postgres
    spec:
      containers:
      - name: postgres
        image: postgres:15-alpine
        ports:
        - containerPort: 5432
        env:
        - name: POSTGRES_DB
          valueFrom:
            configMapKeyRef:
              name: blacknet-config
              key: DATABASE_NAME
        - name: POSTGRES_USER
          value: blacknet
        - name: POSTGRES_PASSWORD
          valueFrom:
            secretKeyRef:
              name: blacknet-secrets
              key: database-password
        volumeMounts:
        - name: postgres-storage
          mountPath: /var/lib/postgresql/data
        resources:
          requests:
            memory: "1Gi"
            cpu: "500m"
          limits:
            memory: "2Gi"
            cpu: "1000m"
  volumeClaimTemplates:
  - metadata:
      name: postgres-storage
    spec:
      accessModes: ["ReadWriteOnce"]
      resources:
        requests:
          storage: 50Gi
```

### API Service Deployment
```yaml
apiVersion: apps/v1
kind: Deployment
metadata:
  name: blacknet-api
  namespace: blacknet-v2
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
        - containerPort: 8000
        envFrom:
        - configMapRef:
            name: blacknet-config
        - secretRef:
            name: blacknet-secrets
        resources:
          requests:
            memory: "512Mi"
            cpu: "250m"
          limits:
            memory: "1Gi"
            cpu: "500m"
        livenessProbe:
          httpGet:
            path: /health
            port: 8000
          initialDelaySeconds: 30
          periodSeconds: 10
        readinessProbe:
          httpGet:
            path: /ready
            port: 8000
          initialDelaySeconds: 5
          periodSeconds: 5
```

### Service Definitions
```yaml
apiVersion: v1
kind: Service
metadata:
  name: blacknet-api
  namespace: blacknet-v2
spec:
  selector:
    app: blacknet-api
  ports:
  - port: 80
    targetPort: 8000
  type: ClusterIP
```

### Ingress Configuration
```yaml
apiVersion: networking.k8s.io/v1
kind: Ingress
metadata:
  name: blacknet-ingress
  namespace: blacknet-v2
  annotations:
    kubernetes.io/ingress.class: nginx
    cert-manager.io/cluster-issuer: letsencrypt-prod
    nginx.ingress.kubernetes.io/ssl-redirect: "true"
    nginx.ingress.kubernetes.io/force-ssl-redirect: "true"
spec:
  tls:
  - hosts:
    - api.blacknet-v2.org
    secretName: blacknet-tls
  rules:
  - host: api.blacknet-v2.org
    http:
      paths:
      - path: /
        pathType: Prefix
        backend:
          service:
            name: blacknet-api
            port:
              number: 80
```

## 🔄 CI/CD Pipeline

### GitHub Actions Workflow
```yaml
name: BlackNET v2 CI/CD

on:
  push:
    branches: [ main, develop ]
  pull_request:
    branches: [ main ]

env:
  REGISTRY: ghcr.io
  IMAGE_NAME: ${{ github.repository }}

jobs:
  test:
    runs-on: ubuntu-latest
    steps:
    - uses: actions/checkout@v3

    - name: Set up Python
      uses: actions/setup-python@v4
      with:
        python-version: '3.11'

    - name: Install dependencies
      run: |
        python -m pip install --upgrade pip
        pip install -r requirements.txt

    - name: Run tests
      run: |
        pytest tests/ -v --cov=./ --cov-report=xml

    - name: Upload coverage
      uses: codecov/codecov-action@v3
      with:
        file: ./coverage.xml

  security-scan:
    runs-on: ubuntu-latest
    steps:
    - uses: actions/checkout@v3

    - name: Run security scan
      uses: securecodewarrior/github-action-add-sarif@v1
      with:
        sarif-file: 'results.sarif'

  build-and-push:
    needs: [test, security-scan]
    runs-on: ubuntu-latest
    if: github.ref == 'refs/heads/main'

    steps:
    - name: Checkout
      uses: actions/checkout@v3

    - name: Log in to Container Registry
      uses: docker/login-action@v2
      with:
        registry: ${{ env.REGISTRY }}
        username: ${{ github.actor }}
        password: ${{ secrets.GITHUB_TOKEN }}

    - name: Extract metadata
      id: meta
      uses: docker/metadata-action@v4
      with:
        images: ${{ env.REGISTRY }}/${{ env.IMAGE_NAME }}
        tags: |
          type=ref,event=branch
          type=ref,event=pr
          type=sha
          type=raw,value=latest,enable={{is_default_branch}}

    - name: Build and push Docker image
      uses: docker/build-push-action@v4
      with:
        context: .
        push: true
        tags: ${{ steps.meta.outputs.tags }}
        labels: ${{ steps.meta.outputs.labels }}
        cache-from: type=gha
        cache-to: type=gha,mode=max

  deploy:
    needs: build-and-push
    runs-on: ubuntu-latest
    if: github.ref == 'refs/heads/main'

    steps:
    - name: Checkout
      uses: actions/checkout@v3

    - name: Configure kubectl
      uses: azure/k8s-set-context@v2
      with:
        method: kubeconfig
        kubeconfig: ${{ secrets.KUBE_CONFIG }}

    - name: Deploy to Kubernetes
      run: |
        kubectl apply -f k8s/
        kubectl rollout status deployment/blacknet-api
        kubectl rollout status deployment/blacknet-frontend
```

## 🔒 Infrastructure as Code

### Terraform Configuration
```hcl
terraform {
  required_providers {
    kubernetes = {
      source  = "hashicorp/kubernetes"
      version = "~> 2.0"
    }
    helm = {
      source  = "hashicorp/helm"
      version = "~> 2.0"
    }
  }
}

provider "kubernetes" {
  config_path = "~/.kube/config"
}

provider "helm" {
  kubernetes {
    config_path = "~/.kube/config"
  }
}

# Create namespace
resource "kubernetes_namespace" "blacknet" {
  metadata {
    name = "blacknet-v2"
    labels = {
      environment = "production"
    }
  }
}

# Deploy PostgreSQL with Helm
resource "helm_release" "postgres" {
  name       = "blacknet-postgres"
  repository = "https://charts.bitnami.com/bitnami"
  chart      = "postgresql"
  namespace  = kubernetes_namespace.blacknet.metadata[0].name

  set {
    name  = "auth.postgresPassword"
    value = var.postgres_password
  }

  set {
    name  = "auth.database"
    value = "blacknet"
  }

  set {
    name  = "metrics.enabled"
    value = "true"
  }
}

# Deploy Redis with Helm
resource "helm_release" "redis" {
  name       = "blacknet-redis"
  repository = "https://charts.bitnami.com/bitnami"
  chart      = "redis"
  namespace  = kubernetes_namespace.blacknet.metadata[0].name

  set {
    name  = "auth.password"
    value = var.redis_password
  }

  set {
    name  = "metrics.enabled"
    value = "true"
  }
}

# Deploy NGINX Ingress Controller
resource "helm_release" "ingress" {
  name       = "nginx-ingress"
  repository = "https://kubernetes.github.io/ingress-nginx"
  chart      = "ingress-nginx"
  namespace  = "ingress-nginx"

  set {
    name  = "controller.service.type"
    value = "LoadBalancer"
  }
}
```

## 📊 Monitoring and Observability

### Prometheus Configuration
```yaml
apiVersion: v1
kind: ConfigMap
metadata:
  name: prometheus-config
  namespace: monitoring
data:
  prometheus.yml: |
    global:
      scrape_interval: 15s
      evaluation_interval: 15s

    scrape_configs:
      - job_name: 'blacknet-api'
        kubernetes_sd_configs:
          - role: pod
        relabel_configs:
          - source_labels: [__meta_kubernetes_pod_label_app]
            regex: blacknet-api
            action: keep
          - source_labels: [__meta_kubernetes_pod_name]
            target_label: pod

      - job_name: 'blacknet-postgres'
        static_configs:
          - targets: ['blacknet-postgres:9187']
```

### Grafana Dashboards
```yaml
apiVersion: v1
kind: ConfigMap
metadata:
  name: grafana-dashboards
  namespace: monitoring
data:
  blacknet-overview.json: |
    {
      "dashboard": {
        "title": "BlackNET v2 Overview",
        "tags": ["blacknet", "overview"],
        "timezone": "UTC",
        "panels": [
          {
            "title": "Active Clients",
            "type": "stat",
            "targets": [
              {
                "expr": "blacknet_clients_active",
                "legendFormat": "Active Clients"
              }
            ]
          }
        ]
      }
    }
```

### ELK Stack Configuration
```yaml
apiVersion: v1
kind: ConfigMap
metadata:
  name: logstash-config
  namespace: logging
data:
  logstash.yml: |
    http.host: "0.0.0.0"
    path.config: /usr/share/logstash/pipeline

  pipelines.yml: |
    - pipeline.id: blacknet-logs
      path.config: "/usr/share/logstash/pipeline/blacknet.conf"

  blacknet.conf: |
    input {
      kubernetes {
        namespace => "blacknet-v2"
      }
    }

    filter {
      json {
        source => "message"
      }

      if [kubernetes][container_name] == "blacknet-api" {
        mutate {
          add_tag => ["api-logs"]
        }
      }
    }

    output {
      elasticsearch {
        hosts => ["elasticsearch:9200"]
        index => "blacknet-%{+YYYY.MM.dd}"
      }
    }
```

## 🔒 Security Hardening

### Network Policies
```yaml
apiVersion: networking.k8s.io/v1
kind: NetworkPolicy
metadata:
  name: blacknet-network-policy
  namespace: blacknet-v2
spec:
  podSelector:
    matchLabels:
      app: blacknet-api
  policyTypes:
  - Ingress
  - Egress
  ingress:
  - from:
    - namespaceSelector:
        matchLabels:
          name: ingress-nginx
    ports:
    - protocol: TCP
      port: 8000
  egress:
  - to:
    - podSelector:
        matchLabels:
          app: blacknet-postgres
    ports:
    - protocol: TCP
      port: 5432
  - to:
    - podSelector:
        matchLabels:
          app: blacknet-redis
    ports:
    - protocol: TCP
      port: 6379
```

### Security Context
```yaml
apiVersion: v1
kind: PodSecurityPolicy
metadata:
  name: blacknet-psp
spec:
  privileged: false
  allowPrivilegeEscalation: false
  runAsUser:
    rule: MustRunAsNonRoot
  seLinux:
    rule: RunAsAny
  fsGroup:
    rule: MustRunAs
    ranges:
    - min: 1000
      max: 65535
  readOnlyRootFilesystem: true
```

## 🚀 Deployment Checklist

### Pre-Deployment
- [ ] Infrastructure provisioned with Terraform
- [ ] Kubernetes cluster configured
- [ ] Container registry set up
- [ ] SSL certificates obtained
- [ ] Secrets created and encrypted
- [ ] Monitoring stack deployed

### Deployment Steps
1. **Build and push containers:**
   ```bash
   docker build -t blacknet/api:latest ./services/api
   docker push blacknet/api:latest
   ```

2. **Deploy to Kubernetes:**
   ```bash
   kubectl apply -f k8s/
   kubectl rollout status deployment/blacknet-api
   ```

3. **Verify deployment:**
   ```bash
   kubectl get pods -n blacknet-v2
   kubectl logs -f deployment/blacknet-api -n blacknet-v2
   ```

4. **Run health checks:**
   ```bash
   curl https://api.blacknet-v2.org/health
   ```

### Post-Deployment
- [ ] Verify all services are running
- [ ] Check monitoring dashboards
- [ ] Test API endpoints
- [ ] Verify SSL certificates
- [ ] Check log aggregation
- [ ] Run security scans

This deployment strategy ensures BlackNET v2 is deployed securely, scalably, and with comprehensive monitoring and observability capabilities.