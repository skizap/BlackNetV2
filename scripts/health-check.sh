#!/bin/bash

# BlackNET v2 Health Check Script
# Comprehensive health monitoring and validation

set -euo pipefail

# Configuration
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_ROOT="$(dirname "$SCRIPT_DIR")"
ENVIRONMENT="${ENVIRONMENT:-production}"
HEALTH_CHECK_TIMEOUT="${HEALTH_CHECK_TIMEOUT:-30}"
RETRY_COUNT="${RETRY_COUNT:-3}"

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

# Function to check API health
check_api_health() {
    local api_url="$1"
    local service_name="$2"

    log_info "Checking $service_name API health at $api_url"

    for i in $(seq 1 $RETRY_COUNT); do
        if curl -f -s --max-time $HEALTH_CHECK_TIMEOUT "$api_url/health" > /dev/null 2>&1; then
            log_success "$service_name API is healthy"
            return 0
        fi

        if [[ $i -lt $RETRY_COUNT ]]; then
            log_warning "Health check attempt $i failed, retrying in 5 seconds..."
            sleep 5
        fi
    done

    log_error "$service_name API health check failed after $RETRY_COUNT attempts"
    return 1
}

# Function to check database connectivity
check_database_health() {
    log_info "Checking database connectivity..."

    # Get database connection details from Kubernetes secrets/configmaps
    local db_host=$(kubectl get configmap blacknet-config -n blacknet-v2-${ENVIRONMENT} -o jsonpath='{.data.DATABASE_HOST}' 2>/dev/null || echo "")
    local db_port=$(kubectl get configmap blacknet-config -n blacknet-v2-${ENVIRONMENT} -o jsonpath='{.data.DATABASE_PORT}' 2>/dev/null || echo "5432")

    if [[ -z "$db_host" ]]; then
        log_error "Could not retrieve database configuration"
        return 1
    fi

    # Check if we can connect to the database service
    if kubectl run pg-test-${ENVIRONMENT}-$(date +%s) \
        --rm -i --restart=Never \
        --image=postgres:15-alpine \
        --namespace blacknet-v2-${ENVIRONMENT} \
        --env="PGPASSWORD=$(kubectl get secret blacknet-secrets -n blacknet-v2-${ENVIRONMENT} -o jsonpath='{.data.database-password}' | base64 -d)" \
        -- pg_isready -h "$db_host" -p "$db_port" -U blacknet > /dev/null 2>&1; then
        log_success "Database connectivity is healthy"
        return 0
    else
        log_error "Database connectivity check failed"
        return 1
    fi
}

# Function to check Redis connectivity
check_redis_health() {
    log_info "Checking Redis connectivity..."

    local redis_host=$(kubectl get configmap blacknet-config -n blacknet-v2-${ENVIRONMENT} -o jsonpath='{.data.REDIS_HOST}' 2>/dev/null || echo "")

    if [[ -z "$redis_host" ]]; then
        log_error "Could not retrieve Redis configuration"
        return 1
    fi

    # Check Redis service
    if kubectl run redis-test-${ENVIRONMENT}-$(date +%s) \
        --rm -i --restart=Never \
        --image=redis:7-alpine \
        --namespace blacknet-v2-${ENVIRONMENT} \
        -- redis-cli -h "$redis_host" ping > /dev/null 2>&1; then
        log_success "Redis connectivity is healthy"
        return 0
    else
        log_error "Redis connectivity check failed"
        return 1
    fi
}

# Function to check Kubernetes resources
check_kubernetes_resources() {
    log_info "Checking Kubernetes resources..."

    local issues=0

    # Check pod status
    local unhealthy_pods=$(kubectl get pods -n blacknet-v2-${ENVIRONMENT} --no-headers | grep -v Running | grep -v Completed | wc -l)
    if [[ $unhealthy_pods -gt 0 ]]; then
        log_warning "Found $unhealthy_pods unhealthy pods"
        kubectl get pods -n blacknet-v2-${ENVIRONMENT} | grep -v Running | grep -v Completed
        issues=$((issues + 1))
    else
        log_success "All pods are in healthy state"
    fi

    # Check service endpoints
    local services_without_endpoints=$(kubectl get endpoints -n blacknet-v2-${ENVIRONMENT} --no-headers | awk '$2 == "<none>" {print $1}' | wc -l)
    if [[ $services_without_endpoints -gt 0 ]]; then
        log_warning "Found $services_without_endpoints services without endpoints"
        kubectl get endpoints -n blacknet-v2-${ENVIRONMENT} | awk '$2 == "<none>" {print $1}'
        issues=$((issues + 1))
    else
        log_success "All services have endpoints"
    fi

    # Check ingress status
    local ingress_count=$(kubectl get ingress -n blacknet-v2-${ENVIRONMENT} --no-headers | wc -l)
    if [[ $ingress_count -gt 0 ]]; then
        local ingress_address=$(kubectl get ingress blacknet-ingress -n blacknet-v2-${ENVIRONMENT} -o jsonpath='{.status.loadBalancer.ingress[0].ip}' 2>/dev/null || echo "")
        if [[ -n "$ingress_address" ]]; then
            log_success "Ingress has load balancer IP: $ingress_address"
        else
            log_warning "Ingress does not have load balancer IP assigned"
            issues=$((issues + 1))
        fi
    fi

    return $issues
}

# Function to check application metrics
check_application_metrics() {
    log_info "Checking application metrics..."

    # Get API service IP
    local api_service_ip=$(kubectl get service blacknet-api -n blacknet-v2-${ENVIRONMENT} -o jsonpath='{.spec.clusterIP}' 2>/dev/null || echo "")

    if [[ -z "$api_service_ip" ]]; then
        log_error "Could not retrieve API service IP"
        return 1
    fi

    # Check metrics endpoint
    if curl -f -s --max-time $HEALTH_CHECK_TIMEOUT "http://$api_service_ip:8000/metrics" > /dev/null 2>&1; then
        log_success "Application metrics endpoint is accessible"
        return 0
    else
        log_warning "Application metrics endpoint is not accessible"
        return 1
    fi
}

# Function to check security status
check_security_status() {
    log_info "Checking security status..."

    local issues=0

    # Check for security-related pods
    local security_pods=$(kubectl get pods -n blacknet-v2-${ENVIRONMENT} -l app=blacknet-security --no-headers | wc -l)
    if [[ $security_pods -eq 0 ]]; then
        log_warning "No security monitoring pods found"
        issues=$((issues + 1))
    else
        log_success "Security monitoring pods are running"
    fi

    # Check network policies
    local network_policies=$(kubectl get networkpolicies -n blacknet-v2-${ENVIRONMENT} --no-headers | wc -l)
    if [[ $network_policies -eq 0 ]]; then
        log_warning "No network policies configured"
        issues=$((issues + 1))
    else
        log_success "Network policies are configured"
    fi

    # Check for security contexts
    local pods_without_security_context=$(kubectl get pods -n blacknet-v2-${ENVIRONMENT} -o jsonpath='{.items[?(@.spec.securityContext.runAsNonRoot!=true)].metadata.name}' | wc -w)
    if [[ $pods_without_security_context -gt 0 ]]; then
        log_warning "Found $pods_without_security_context pods without proper security context"
        issues=$((issues + 1))
    else
        log_success "All pods have proper security contexts"
    fi

    return $issues
}

# Function to check monitoring stack
check_monitoring_stack() {
    log_info "Checking monitoring stack..."

    local issues=0

    # Check Prometheus
    if kubectl get pods -n monitoring -l app=prometheus --no-headers | grep -q Running; then
        log_success "Prometheus is running"
    else
        log_warning "Prometheus is not running"
        issues=$((issues + 1))
    fi

    # Check Grafana
    if kubectl get pods -n monitoring -l app=grafana --no-headers | grep -q Running; then
        log_success "Grafana is running"
    else
        log_warning "Grafana is not running"
        issues=$((issues + 1))
    fi

    # Check AlertManager
    if kubectl get pods -n monitoring -l app=alertmanager --no-headers | grep -q Running; then
        log_success "AlertManager is running"
    else
        log_warning "AlertManager is not running"
        issues=$((issues + 1))
    fi

    return $issues
}

# Function to generate health report
generate_health_report() {
    local report_file="health_report_${ENVIRONMENT}_$(date +%Y%m%d_%H%M%S).json"

    cat << EOF > "$report_file"
{
  "health_check": {
    "timestamp": "$(date -Iseconds)",
    "environment": "$ENVIRONMENT",
    "overall_status": "$1",
    "checks": {
      "api_health": "$2",
      "database_health": "$3",
      "redis_health": "$4",
      "kubernetes_resources": "$5",
      "application_metrics": "$6",
      "security_status": "$7",
      "monitoring_stack": "$8"
    }
  }
}
EOF

    log_info "Health report generated: $report_file"
}

# Function to send health notification
send_health_notification() {
    local status="$1"
    local message="$2"

    log_info "Sending health notification..."

    # Send to Slack (if configured)
    if [[ -n "${SLACK_WEBHOOK_URL:-}" ]]; then
        curl -X POST -H 'Content-type: application/json' \
            --data "{\"text\":\"🏥 BlackNET v2 Health Check $status: $message\"}" \
            "$SLACK_WEBHOOK_URL" 2>/dev/null || true
    fi

    # Send to Discord (if configured)
    if [[ -n "${DISCORD_WEBHOOK_URL:-}" ]]; then
        curl -X POST -H 'Content-type: application/json' \
            --data "{\"content\":\"🏥 BlackNET v2 Health Check $status: $message\"}" \
            "$DISCORD_WEBHOOK_URL" 2>/dev/null || true
    fi
}

# Main health check function
main() {
    log_info "Starting BlackNET v2 health check"
    log_info "Environment: $ENVIRONMENT"

    local overall_status="HEALTHY"
    local issues=0

    # Perform health checks
    local api_status="HEALTHY"
    local db_status="HEALTHY"
    local redis_status="HEALTHY"
    local k8s_status="HEALTHY"
    local metrics_status="HEALTHY"
    local security_status="HEALTHY"
    local monitoring_status="HEALTHY"

    # API Health Check
    if ! check_api_health "http://blacknet-api.blacknet-v2-${ENVIRONMENT}.svc.cluster.local:8000" "API"; then
        api_status="UNHEALTHY"
        issues=$((issues + 1))
    fi

    # Database Health Check
    if ! check_database_health; then
        db_status="UNHEALTHY"
        issues=$((issues + 1))
    fi

    # Redis Health Check
    if ! check_redis_health; then
        redis_status="UNHEALTHY"
        issues=$((issues + 1))
    fi

    # Kubernetes Resources Check
    if ! check_kubernetes_resources; then
        k8s_status="ISSUES_FOUND"
        issues=$((issues + 1))
    fi

    # Application Metrics Check
    if ! check_application_metrics; then
        metrics_status="UNHEALTHY"
        issues=$((issues + 1))
    fi

    # Security Status Check
    if ! check_security_status; then
        security_status="ISSUES_FOUND"
        issues=$((issues + 1))
    fi

    # Monitoring Stack Check
    if ! check_monitoring_stack; then
        monitoring_status="ISSUES_FOUND"
        issues=$((issues + 1))
    fi

    # Determine overall status
    if [[ $issues -gt 0 ]]; then
        if [[ $issues -gt 3 ]]; then
            overall_status="CRITICAL"
        else
            overall_status="WARNING"
        fi
    fi

    # Generate health report
    generate_health_report "$overall_status" "$api_status" "$db_status" "$redis_status" "$k8s_status" "$metrics_status" "$security_status" "$monitoring_status"

    # Send notification
    send_health_notification "$overall_status" "Found $issues health issues in $ENVIRONMENT environment"

    # Output results
    echo ""
    echo "========================================"
    echo "BlackNET v2 Health Check Results"
    echo "========================================"
    echo "Environment: $ENVIRONMENT"
    echo "Overall Status: $overall_status"
    echo "Issues Found: $issues"
    echo "Timestamp: $(date)"
    echo "========================================"

    if [[ $issues -gt 0 ]]; then
        log_warning "Health check completed with $issues issues"
        exit 1
    else
        log_success "All health checks passed"
        exit 0
    fi
}

# Parse command line arguments
while [[ $# -gt 0 ]]; do
    case $1 in
        --environment=*)
            ENVIRONMENT="${1#*=}"
            shift
            ;;
        --timeout=*)
            HEALTH_CHECK_TIMEOUT="${1#*=}"
            shift
            ;;
        --retry=*)
            RETRY_COUNT="${1#*=}"
            shift
            ;;
        --help)
            echo "Usage: $0 [OPTIONS]"
            echo "Options:"
            echo "  --environment=ENV          Environment (production, staging, development)"
            echo "  --timeout=SECONDS         Health check timeout in seconds"
            echo "  --retry=COUNT            Number of retry attempts"
            echo "  --help                   Show this help message"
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