#!/bin/bash

# BlackNET v2 Rollback Script
# Automated rollback functionality for deployment failures

set -euo pipefail

# Configuration
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_ROOT="$(dirname "$SCRIPT_DIR")"
ENVIRONMENT="${ENVIRONMENT:-production}"
ROLLBACK_TYPE="${ROLLBACK_TYPE:-deployment}"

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

# Function to find latest backup
find_latest_backup() {
    log_info "Finding latest deployment backup..."

    local backups=()
    while IFS= read -r -d '' backup; do
        backups+=("$backup")
    done < <(find backups -name "deployment_*" -type d -print0 | sort -z)

    if [[ ${#backups[@]} -eq 0 ]]; then
        log_error "No deployment backups found"
        exit 1
    fi

    # Return the latest backup
    echo "${backups[-1]}"
}

# Function to rollback to previous deployment
rollback_deployment() {
    log_info "Rolling back to previous deployment..."

    # Find the latest backup
    local latest_backup=$(find_latest_backup)
    log_info "Using backup: $latest_backup"

    # Restore Kubernetes resources
    if [[ -f "$latest_backup/resources.yaml" ]]; then
        kubectl apply -f "$latest_backup/resources.yaml" -n blacknet-v2-${ENVIRONMENT}
        log_success "Kubernetes resources restored"
    fi

    # Restore ConfigMaps
    if [[ -f "$latest_backup/configmaps.yaml" ]]; then
        kubectl apply -f "$latest_backup/configmaps.yaml" -n blacknet-v2-${ENVIRONMENT}
        log_success "ConfigMaps restored"
    fi

    # Note: Secrets are not restored automatically for security reasons
    log_warning "Secrets need to be restored manually if required"
}

# Function to rollback database
rollback_database() {
    log_info "Rolling back database..."

    # Find the latest database backup
    local latest_db_backup=$(find backups/database -name "*.sql.gz" -type f -print0 | xargs -0 ls -t | head -1)

    if [[ -z "$latest_db_backup" ]]; then
        log_error "No database backup found"
        exit 1
    fi

    log_info "Using database backup: $latest_db_backup"

    # Create database rollback job
    cat <<EOF | kubectl apply -f -
apiVersion: batch/v1
kind: Job
metadata:
  name: blacknet-db-rollback-${ENVIRONMENT}-$(date +%s)
  namespace: blacknet-v2-${ENVIRONMENT}
spec:
  template:
    spec:
      containers:
      - name: db-rollback
        image: postgres:15-alpine
        command:
        - /bin/bash
        - -c
        - |
          gunzip -c /backup/backup.sql.gz | psql -h \$DB_HOST -U \$DB_USER -d \$DB_NAME
        env:
        - name: DB_HOST
          valueFrom:
            configMapKeyRef:
              name: blacknet-config
              key: DATABASE_HOST
        - name: DB_USER
          value: blacknet
        - name: DB_NAME
          valueFrom:
            configMapKeyRef:
              name: blacknet-config
              key: DATABASE_NAME
        - name: PGPASSWORD
          valueFrom:
            secretKeyRef:
              name: blacknet-secrets
              key: database-password
        volumeMounts:
        - name: db-backup
          mountPath: /backup
      volumes:
      - name: db-backup
        configMap:
          name: db-backup-config
      restartPolicy: Never
EOF

    # Create ConfigMap with backup data
    kubectl create configmap db-backup-config \
        --from-file=backup.sql.gz="$latest_db_backup" \
        -n blacknet-v2-${ENVIRONMENT} \
        --dry-run=client -o yaml | kubectl apply -f -

    # Wait for rollback to complete
    kubectl wait --for=condition=complete job/blacknet-db-rollback-${ENVIRONMENT} -n blacknet-v2-${ENVIRONMENT} --timeout=1800s

    log_success "Database rollback completed"
}

# Function to rollback to specific version
rollback_to_version() {
    local target_version="$1"

    log_info "Rolling back to version: $target_version"

    # Find backup for specific version
    local version_backup="backups/deployment_$target_version"

    if [[ ! -d "$version_backup" ]]; then
        log_error "Backup for version $target_version not found"
        exit 1
    fi

    # Restore from specific backup
    if [[ -f "$version_backup/resources.yaml" ]]; then
        kubectl apply -f "$version_backup/resources.yaml" -n blacknet-v2-${ENVIRONMENT}
    fi

    if [[ -f "$version_backup/configmaps.yaml" ]]; then
        kubectl apply -f "$version_backup/configmaps.yaml" -n blacknet-v2-${ENVIRONMENT}
    fi

    log_success "Rollback to version $target_version completed"
}

# Function to rollback configuration
rollback_configuration() {
    log_info "Rolling back configuration..."

    # Find latest configuration backup
    local latest_config_backup=$(find backups/config -name "*.tar.gz" -type f -print0 | xargs -0 ls -t | head -1)

    if [[ -z "$latest_config_backup" ]]; then
        log_error "No configuration backup found"
        exit 1
    fi

    log_info "Using configuration backup: $latest_config_backup"

    # Extract and apply configuration
    local temp_dir=$(mktemp -d)
    tar -xzf "$latest_config_backup" -C "$temp_dir"

    # Apply configuration files
    if [[ -f "$temp_dir/configmaps.yaml" ]]; then
        kubectl apply -f "$temp_dir/configmaps.yaml" -n blacknet-v2-${ENVIRONMENT}
    fi

    # Clean up
    rm -rf "$temp_dir"

    log_success "Configuration rollback completed"
}

# Function to verify rollback
verify_rollback() {
    log_info "Verifying rollback..."

    # Check if services are running
    local api_pods=$(kubectl get pods -l app=blacknet-api -n blacknet-v2-${ENVIRONMENT} --no-headers | wc -l)
    local frontend_pods=$(kubectl get pods -l app=blacknet-frontend -n blacknet-v2-${ENVIRONMENT} --no-headers | wc -l)

    if [[ $api_pods -eq 0 ]]; then
        log_error "No API pods running after rollback"
        return 1
    fi

    if [[ $frontend_pods -eq 0 ]]; then
        log_error "No frontend pods running after rollback"
        return 1
    fi

    # Check service health
    local api_service_ip=$(kubectl get service blacknet-api -n blacknet-v2-${ENVIRONMENT} -o jsonpath='{.spec.clusterIP}')

    if ! curl -f "http://$api_service_ip/health" &> /dev/null; then
        log_error "API health check failed after rollback"
        return 1
    fi

    log_success "Rollback verification completed"
    return 0
}

# Function to send rollback notification
send_rollback_notification() {
    local status="$1"
    local message="$2"

    log_info "Sending rollback notification..."

    # Send to Slack (if configured)
    if [[ -n "${SLACK_WEBHOOK_URL:-}" ]]; then
        curl -X POST -H 'Content-type: application/json' \
            --data "{\"text\":\"🔄 BlackNET v2 Rollback $status: $message\"}" \
            "$SLACK_WEBHOOK_URL"
    fi

    # Send to Discord (if configured)
    if [[ -n "${DISCORD_WEBHOOK_URL:-}" ]]; then
        curl -X POST -H 'Content-type: application/json' \
            --data "{\"content\":\"🔄 BlackNET v2 Rollback $status: $message\"}" \
            "$DISCORD_WEBHOOK_URL"
    fi
}

# Function to cleanup after rollback
cleanup_after_rollback() {
    log_info "Cleaning up after rollback..."

    # Remove temporary ConfigMaps
    kubectl delete configmap db-backup-config -n blacknet-v2-${ENVIRONMENT} --ignore-not-found=true

    # Remove completed jobs
    kubectl delete job -l app=blacknet-rollback -n blacknet-v2-${ENVIRONMENT} --ignore-not-found=true

    log_success "Cleanup completed"
}

# Main rollback function
main() {
    log_info "Starting BlackNET v2 rollback"
    log_info "Environment: $ENVIRONMENT"
    log_info "Rollback Type: $ROLLBACK_TYPE"

    # Start rollback
    send_rollback_notification "STARTED" "Rollback started for $ENVIRONMENT environment"

    # Execute rollback based on type
    case "$ROLLBACK_TYPE" in
        "deployment")
            rollback_deployment
            ;;
        "database")
            rollback_database
            ;;
        "configuration")
            rollback_configuration
            ;;
        "version")
            if [[ -z "${TARGET_VERSION:-}" ]]; then
                log_error "TARGET_VERSION must be specified for version rollback"
                exit 1
            fi
            rollback_to_version "$TARGET_VERSION"
            ;;
        "full")
            rollback_deployment
            rollback_database
            rollback_configuration
            ;;
        *)
            log_error "Unknown rollback type: $ROLLBACK_TYPE"
            exit 1
            ;;
    esac

    # Verify rollback
    if verify_rollback; then
        send_rollback_notification "COMPLETED" "Rollback completed successfully for $ENVIRONMENT environment"
        log_success "BlackNET v2 rollback completed successfully!"
    else
        send_rollback_notification "FAILED" "Rollback verification failed for $ENVIRONMENT environment"
        log_error "Rollback verification failed"
        exit 1
    fi

    # Cleanup
    cleanup_after_rollback
}

# Error handling
trap 'log_error "Rollback failed at line $LINENO"; send_rollback_notification "FAILED" "Rollback failed at line $LINENO"' ERR

# Parse command line arguments
while [[ $# -gt 0 ]]; do
    case $1 in
        --environment=*)
            ENVIRONMENT="${1#*=}"
            shift
            ;;
        --rollback-type=*)
            ROLLBACK_TYPE="${1#*=}"
            shift
            ;;
        --target-version=*)
            TARGET_VERSION="${1#*=}"
            shift
            ;;
        --help)
            echo "Usage: $0 [OPTIONS]"
            echo "Options:"
            echo "  --environment=ENV          Environment (production, staging, development)"
            echo "  --rollback-type=TYPE       Rollback type (deployment, database, configuration, version, full)"
            echo "  --target-version=VERSION   Target version for version rollback"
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