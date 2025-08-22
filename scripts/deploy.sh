#!/bin/bash

# BlackNET v2 Deployment Script
# Comprehensive deployment automation for production environments

set -euo pipefail

# Configuration
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_ROOT="$(dirname "$SCRIPT_DIR")"
ENVIRONMENT="${ENVIRONMENT:-production}"
DEPLOYMENT_TYPE="${DEPLOYMENT_TYPE:-rolling}"
ROLLBACK_ENABLED="${ROLLBACK_ENABLED:-true}"

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

# Logging functions
log_info() {
    echo -e "${BLUE}[INFO]${NC} $1"
}

log_success() {
    echo -e "${GREEN}[SUCCESS]${NC} $1"
}

log_warning() {
    echo -e "${YELLOW}[WARNING]${NC} $1"
}

log_error() {
    echo -e "${RED}[ERROR]${NC} $1"
}

# Function to check prerequisites
check_prerequisites() {
    log_info "Checking deployment prerequisites..."

    # Check required tools
    local required_tools=("docker" "kubectl" "helm" "git")
    for tool in "${required_tools[@]}"; do
        if ! command -v "$tool" &> /dev/null; then
            log_error "Required tool '$tool' is not installed"
            exit 1
        fi
    done

    # Check kubectl context
    local current_context=$(kubectl config current-context)
    log_info "Current Kubernetes context: $current_context"

    if [[ "$ENVIRONMENT" == "production" ]]; then
        if [[ "$current_context" != *"prod"* ]]; then
            log_warning "Current context may not be production: $current_context"
            read -p "Continue with deployment? (y/N): " -n 1 -r
            echo
            if [[ ! $REPLY =~ ^[Yy]$ ]]; then
                exit 1
            fi
        fi
    fi

    # Check if namespace exists
    if ! kubectl get namespace "blacknet-v2-$ENVIRONMENT" &> /dev/null; then
        log_error "Namespace 'blacknet-v2-$ENVIRONMENT' does not exist"
        exit 1
    fi

    log_success "Prerequisites check completed"
}

# Function to build and push Docker images
build_and_push_images() {
    log_info "Building and pushing Docker images..."

    local registry="${DOCKER_REGISTRY:-ghcr.io}"
    local repository="${DOCKER_REPOSITORY:-your-org/blacknet-v2}"
    local tag="${DOCKER_TAG:-$(git rev-parse --short HEAD)}"

    # Build API image
    log_info "Building API image..."
    docker build -t "$registry/$repository/api:$tag" \
                 -t "$registry/$repository/api:latest" \
                 -f docker/Dockerfile.api \
                 --build-arg NODE_ENV=production \
                 --build-arg BUILD_ENV="$ENVIRONMENT" \
                 .

    # Build frontend image
    log_info "Building frontend image..."
    docker build -t "$registry/$repository/frontend:$tag" \
                 -t "$registry/$repository/frontend:latest" \
                 -f docker/Dockerfile.frontend \
                 --build-arg NODE_ENV=production \
                 --build-arg BUILD_ENV="$ENVIRONMENT" \
                 .

    # Push images
    log_info "Pushing images to registry..."
    docker push "$registry/$repository/api:$tag"
    docker push "$registry/$repository/api:latest"
    docker push "$registry/$repository/frontend:$tag"
    docker push "$registry/$repository/frontend:latest"

    log_success "Docker images built and pushed"
}

# Function to run database migrations
run_database_migrations() {
    log_info "Running database migrations..."

    # Create migration job
    cat <<EOF | kubectl apply -f -
apiVersion: batch/v1
kind: Job
metadata:
  name: blacknet-migration-${ENVIRONMENT}-$(date +%s)
  namespace: blacknet-v2-${ENVIRONMENT}
spec:
  template:
    spec:
      containers:
      - name: migration
        image: ${DOCKER_REGISTRY:-ghcr.io}/${DOCKER_REPOSITORY:-your-org/blacknet-v2}/api:latest
        command: ["npm", "run", "migrate"]
        envFrom:
        - configMapRef:
            name: blacknet-config
        - secretRef:
            name: blacknet-secrets
        env:
        - name: NODE_ENV
          value: "${ENVIRONMENT}"
      restartPolicy: Never
EOF

    # Wait for migration to complete
    log_info "Waiting for migration to complete..."
    kubectl wait --for=condition=complete job/blacknet-migration-${ENVIRONMENT} -n blacknet-v2-${ENVIRONMENT} --timeout=300s

    # Check migration status
    local job_status=$(kubectl get job blacknet-migration-${ENVIRONMENT} -n blacknet-v2-${ENVIRONMENT} -o jsonpath='{.status.conditions[0].type}')

    if [[ "$job_status" != "Complete" ]]; then
        log_error "Database migration failed"
        kubectl logs job/blacknet-migration-${ENVIRONMENT} -n blacknet-v2-${ENVIRONMENT}
        exit 1
    fi

    log_success "Database migrations completed"
}

# Function to backup current deployment
backup_current_deployment() {
    if [[ "$ROLLBACK_ENABLED" != "true" ]]; then
        log_info "Skipping backup (rollback disabled)"
        return 0
    fi

    log_info "Creating deployment backup..."

    local timestamp=$(date +%Y%m%d_%H%M%S)
    local backup_dir="backups/deployment_$timestamp"

    mkdir -p "$backup_dir"

    # Backup Kubernetes resources
    kubectl get all -n blacknet-v2-${ENVIRONMENT} -o yaml > "$backup_dir/resources.yaml"
    kubectl get configmap -n blacknet-v2-${ENVIRONMENT} -o yaml > "$backup_dir/configmaps.yaml"
    kubectl get secret -n blacknet-v2-${ENVIRONMENT} -o yaml > "$backup_dir/secrets.yaml"

    # Create backup manifest
    cat <<EOF > "$backup_dir/backup_manifest.yaml"
apiVersion: v1
kind: ConfigMap
metadata:
  name: deployment-backup-$timestamp
  namespace: blacknet-v2-${ENVIRONMENT}
data:
  timestamp: "$timestamp"
  environment: "$ENVIRONMENT"
  git_commit: "$(git rev-parse HEAD)"
  docker_tag: "${DOCKER_TAG:-$(git rev-parse --short HEAD)}"
  backup_files:
    - resources.yaml
    - configmaps.yaml
    - secrets.yaml
EOF

    kubectl apply -f "$backup_dir/backup_manifest.yaml"

    log_success "Deployment backup created: $backup_dir"
}

# Function to deploy to Kubernetes
deploy_to_kubernetes() {
    log_info "Deploying to Kubernetes..."

    local tag="${DOCKER_TAG:-$(git rev-parse --short HEAD)}"

    # Update image tags in deployment
    if [[ "$DEPLOYMENT_TYPE" == "blue-green" ]]; then
        deploy_blue_green "$tag"
    else
        deploy_rolling "$tag"
    fi

    log_success "Deployment completed"
}

# Function to perform rolling deployment
deploy_rolling() {
    local tag="$1"

    log_info "Performing rolling deployment..."

    # Update API deployment
    kubectl set image deployment/blacknet-api \
        api="$DOCKER_REGISTRY/$DOCKER_REPOSITORY/api:$tag" \
        -n blacknet-v2-${ENVIRONMENT}

    # Update frontend deployment
    kubectl set image deployment/blacknet-frontend \
        frontend="$DOCKER_REGISTRY/$DOCKER_REPOSITORY/frontend:$tag" \
        -n blacknet-v2-${ENVIRONMENT}

    # Wait for rollout to complete
    log_info "Waiting for API rollout to complete..."
    kubectl rollout status deployment/blacknet-api -n blacknet-v2-${ENVIRONMENT} --timeout=600s

    log_info "Waiting for frontend rollout to complete..."
    kubectl rollout status deployment/blacknet-frontend -n blacknet-v2-${ENVIRONMENT} --timeout=600s
}

# Function to perform blue-green deployment
deploy_blue_green() {
    local tag="$1"

    log_info "Performing blue-green deployment..."

    # Create green environment
    local green_namespace="blacknet-v2-${ENVIRONMENT}-green"

    # Deploy to green environment
    sed "s/blacknet-v2-${ENVIRONMENT}/$green_namespace/g" k8s/ | kubectl apply -f -

    # Update images in green environment
    kubectl set image deployment/blacknet-api -n $green_namespace \
        api="$DOCKER_REGISTRY/$DOCKER_REPOSITORY/api:$tag"

    kubectl set image deployment/blacknet-frontend -n $green_namespace \
        frontend="$DOCKER_REGISTRY/$DOCKER_REPOSITORY/frontend:$tag"

    # Wait for green environment to be ready
    kubectl wait --for=condition=available --timeout=600s deployment/blacknet-api -n $green_namespace
    kubectl wait --for=condition=available --timeout=600s deployment/blacknet-frontend -n $green_namespace

    # Run smoke tests on green environment
    if run_smoke_tests "$green_namespace"; then
        # Switch traffic to green environment
        switch_traffic_to_green "$green_namespace"

        # Cleanup blue environment
        kubectl delete namespace "blacknet-v2-${ENVIRONMENT}-blue" --ignore-not-found=true

        # Rename green to blue for next deployment
        kubectl get namespace $green_namespace -o yaml | \
            sed "s/name: $green_namespace/name: blacknet-v2-${ENVIRONMENT}-blue/" | \
            kubectl apply -f -
    else
        log_error "Smoke tests failed, rolling back..."
        kubectl delete namespace $green_namespace
        exit 1
    fi
}

# Function to run smoke tests
run_smoke_tests() {
    local namespace="$1"

    log_info "Running smoke tests on $namespace..."

    # Wait for services to be ready
    sleep 30

    # Get service URL
    local api_service_ip=$(kubectl get service blacknet-api -n $namespace -o jsonpath='{.spec.clusterIP}')
    local api_service_port=$(kubectl get service blacknet-api -n $namespace -o jsonpath='{.spec.ports[0].port}')

    # Run basic health check
    if curl -f "http://$api_service_ip:$api_service_port/health" &> /dev/null; then
        log_success "Smoke tests passed"
        return 0
    else
        log_error "Smoke tests failed"
        return 1
    fi
}

# Function to switch traffic to green environment
switch_traffic_to_green() {
    local green_namespace="$1"

    log_info "Switching traffic to green environment..."

    # Update ingress to point to green environment
    kubectl patch ingress blacknet-ingress -n blacknet-v2-${ENVIRONMENT} \
        --type=json -p "[{\"op\": \"replace\", \"path\": \"/spec/rules/0/http/paths/0/backend/service/name\", \"value\": \"blacknet-api\"}]"

    kubectl patch ingress blacknet-ingress -n blacknet-v2-${ENVIRONMENT} \
        --type=json -p "[{\"op\": \"replace\", \"path\": \"/spec/rules/0/http/paths/0/backend/service/port/number\", \"value\": 80}]"

    # Update service selector to point to green deployment
    kubectl patch service blacknet-api -n blacknet-v2-${ENVIRONMENT} \
        --type=json -p "[{\"op\": \"replace\", \"path\": \"/spec/selector\", \"value\": {\"app\": \"blacknet-api\", \"environment\": \"green\"}}]"
}

# Function to rollback deployment
rollback_deployment() {
    log_info "Rolling back deployment..."

    if [[ "$DEPLOYMENT_TYPE" == "blue-green" ]]; then
        # Switch traffic back to blue environment
        kubectl patch service blacknet-api -n blacknet-v2-${ENVIRONMENT} \
            --type=json -p "[{\"op\": \"replace\", \"path\": \"/spec/selector\", \"value\": {\"app\": \"blacknet-api\", \"environment\": \"blue\"}}]"
    else
        # Rolling back to previous image
        kubectl rollout undo deployment/blacknet-api -n blacknet-v2-${ENVIRONMENT}
        kubectl rollout undo deployment/blacknet-frontend -n blacknet-v2-${ENVIRONMENT}
    fi

    log_success "Rollback completed"
}

# Function to run post-deployment tests
run_post_deployment_tests() {
    log_info "Running post-deployment tests..."

    # Wait for services to be ready
    sleep 60

    # Run integration tests
    if [[ -f "tests/integration/run_tests.sh" ]]; then
        ./tests/integration/run_tests.sh
    fi

    # Run security tests
    if [[ -f "tests/security/run_security_tests.sh" ]]; then
        ./tests/security/run_security_tests.sh
    fi

    log_success "Post-deployment tests completed"
}

# Function to send deployment notification
send_deployment_notification() {
    local status="$1"
    local message="$2"

    log_info "Sending deployment notification..."

    # Send to Slack (if configured)
    if [[ -n "${SLACK_WEBHOOK_URL:-}" ]]; then
        curl -X POST -H 'Content-type: application/json' \
            --data "{\"text\":\"🚀 BlackNET v2 Deployment $status: $message\"}" \
            "$SLACK_WEBHOOK_URL"
    fi

    # Send to Discord (if configured)
    if [[ -n "${DISCORD_WEBHOOK_URL:-}" ]]; then
        curl -X POST -H 'Content-type: application/json' \
            --data "{\"content\":\"🚀 BlackNET v2 Deployment $status: $message\"}" \
            "$DISCORD_WEBHOOK_URL"
    fi
}

# Main deployment function
main() {
    log_info "Starting BlackNET v2 deployment"
    log_info "Environment: $ENVIRONMENT"
    log_info "Deployment Type: $DEPLOYMENT_TYPE"

    # Start deployment
    send_deployment_notification "STARTED" "Deployment started for $ENVIRONMENT environment"

    # Execute deployment steps
    check_prerequisites

    if [[ "$SKIP_BUILD" != "true" ]]; then
        build_and_push_images
    fi

    backup_current_deployment
    run_database_migrations
    deploy_to_kubernetes
    run_post_deployment_tests

    # Deployment completed successfully
    send_deployment_notification "COMPLETED" "Deployment completed successfully for $ENVIRONMENT environment"
    log_success "BlackNET v2 deployment completed successfully!"
}

# Error handling
trap 'log_error "Deployment failed at line $LINENO"; send_deployment_notification "FAILED" "Deployment failed at line $LINENO"; rollback_deployment' ERR

# Parse command line arguments
while [[ $# -gt 0 ]]; do
    case $1 in
        --environment=*)
            ENVIRONMENT="${1#*=}"
            shift
            ;;
        --deployment-type=*)
            DEPLOYMENT_TYPE="${1#*=}"
            shift
            ;;
        --skip-build)
            SKIP_BUILD=true
            shift
            ;;
        --no-rollback)
            ROLLBACK_ENABLED=false
            shift
            ;;
        --help)
            echo "Usage: $0 [OPTIONS]"
            echo "Options:"
            echo "  --environment=ENV          Environment (production, staging, development)"
            echo "  --deployment-type=TYPE     Deployment type (rolling, blue-green)"
            echo "  --skip-build               Skip Docker image building"
            echo "  --no-rollback              Disable rollback functionality"
            echo "  --help                     Show this help message"
            exit 0
            ;;
        *)
            log_error "Unknown option: $1"
            exit 1
            ;;
    esac
done

# Run main function
main "$@"