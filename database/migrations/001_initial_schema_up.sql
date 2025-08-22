-- Migration: Initial Schema
-- Version: 001_initial_schema
-- Description: Create the complete BlackNET v2 database schema with all tables, indexes, and security features
-- Created: 2024-01-01T00:00:00

BEGIN;

-- Enable required extensions
CREATE EXTENSION IF NOT EXISTS "uuid-ossp";
CREATE EXTENSION IF NOT EXISTS "pgcrypto";
CREATE EXTENSION IF NOT EXISTS "pg_stat_statements";

-- ========================================
-- CORE TABLES
-- ========================================

-- Users table with enhanced security
CREATE TABLE users (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    username VARCHAR(50) UNIQUE NOT NULL,
    email VARCHAR(255) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    salt VARCHAR(64) NOT NULL,
    role VARCHAR(20) NOT NULL DEFAULT 'user' CHECK (role IN ('admin', 'analyst', 'user')),
    is_active BOOLEAN DEFAULT true,
    is_verified BOOLEAN DEFAULT false,
    mfa_secret VARCHAR(255),
    mfa_enabled BOOLEAN DEFAULT false,
    last_login_at TIMESTAMP,
    failed_login_attempts INTEGER DEFAULT 0,
    locked_until TIMESTAMP,
    password_changed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP
);

-- Sessions table for JWT token management
CREATE TABLE sessions (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    user_id UUID NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    token_hash VARCHAR(255) NOT NULL,
    ip_address INET NOT NULL,
    user_agent TEXT,
    expires_at TIMESTAMP NOT NULL,
    revoked_at TIMESTAMP,
    revoked_by UUID REFERENCES users(id),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Clients table for botnet client management
CREATE TABLE clients (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    client_id VARCHAR(64) UNIQUE NOT NULL,
    hostname VARCHAR(255),
    ip_address INET NOT NULL,
    mac_address MACADDR,
    operating_system VARCHAR(100),
    os_version VARCHAR(50),
    architecture VARCHAR(20),
    country_code CHAR(2),
    region VARCHAR(100),
    city VARCHAR(100),
    latitude DECIMAL(10,8),
    longitude DECIMAL(11,8),
    status VARCHAR(20) DEFAULT 'offline' CHECK (status IN ('online', 'offline', 'suspended')),
    last_seen_at TIMESTAMP,
    first_seen_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP
);

-- Commands table for command management
CREATE TABLE commands (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    user_id UUID NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    command_type VARCHAR(50) NOT NULL,
    command_data JSONB NOT NULL,
    status VARCHAR(20) DEFAULT 'queued' CHECK (status IN ('queued', 'executing', 'completed', 'failed', 'cancelled')),
    priority INTEGER DEFAULT 0,
    scheduled_at TIMESTAMP,
    executed_at TIMESTAMP,
    completed_at TIMESTAMP,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Command targets table for command-to-client mapping
CREATE TABLE command_targets (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    command_id UUID NOT NULL REFERENCES commands(id) ON DELETE CASCADE,
    client_id UUID NOT NULL REFERENCES clients(id) ON DELETE CASCADE,
    status VARCHAR(20) DEFAULT 'pending' CHECK (status IN ('pending', 'executing', 'completed', 'failed')),
    result TEXT,
    error_message TEXT,
    execution_time_ms INTEGER,
    executed_at TIMESTAMP,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(command_id, client_id)
);

-- Malware templates table
CREATE TABLE malware_templates (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    name VARCHAR(100) NOT NULL,
    description TEXT,
    platform VARCHAR(20) NOT NULL CHECK (platform IN ('windows', 'linux', 'macos')),
    language VARCHAR(20) NOT NULL CHECK (language IN ('python', 'c', 'go', 'rust')),
    template_data JSONB NOT NULL,
    version VARCHAR(20) NOT NULL,
    is_active BOOLEAN DEFAULT true,
    created_by UUID NOT NULL REFERENCES users(id),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Generated malware table
CREATE TABLE generated_malware (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    template_id UUID NOT NULL REFERENCES malware_templates(id),
    user_id UUID NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    configuration JSONB NOT NULL,
    file_hash VARCHAR(64) NOT NULL,
    file_size INTEGER NOT NULL,
    download_url VARCHAR(500),
    expires_at TIMESTAMP,
    download_count INTEGER DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(file_hash)
);

-- ========================================
-- PARTITIONED TABLES
-- ========================================

-- Audit logs table (partitioned by month)
CREATE TABLE audit_logs (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    user_id UUID REFERENCES users(id),
    client_id UUID REFERENCES clients(id),
    action VARCHAR(100) NOT NULL,
    resource_type VARCHAR(50) NOT NULL,
    resource_id UUID,
    old_values JSONB,
    new_values JSONB,
    ip_address INET,
    user_agent TEXT,
    timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    session_id UUID REFERENCES sessions(id)
) PARTITION BY RANGE (timestamp);

-- System metrics table (partitioned by day)
CREATE TABLE system_metrics (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    metric_type VARCHAR(50) NOT NULL,
    metric_name VARCHAR(100) NOT NULL,
    value DECIMAL(15,6) NOT NULL,
    labels JSONB,
    timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) PARTITION BY RANGE (timestamp);

-- Create initial partitions for audit_logs (next 12 months)
DO $$
DECLARE
    start_date DATE := date_trunc('month', CURRENT_DATE);
    end_date DATE := start_date + INTERVAL '12 months';
    partition_date DATE := start_date;
BEGIN
    WHILE partition_date < end_date LOOP
        EXECUTE format(
            'CREATE TABLE IF NOT EXISTS audit_logs_y%sm%s PARTITION OF audit_logs FOR VALUES FROM (%L) TO (%L)',
            to_char(partition_date, 'YYYY'),
            to_char(partition_date, 'MM'),
            partition_date,
            partition_date + INTERVAL '1 month'
        );
        partition_date := partition_date + INTERVAL '1 month';
    END LOOP;
END $$;

-- Create initial partitions for system_metrics (next 30 days)
DO $$
DECLARE
    start_date DATE := date_trunc('day', CURRENT_DATE);
    end_date DATE := start_date + INTERVAL '30 days';
    partition_date DATE := start_date;
BEGIN
    WHILE partition_date < end_date LOOP
        EXECUTE format(
            'CREATE TABLE IF NOT EXISTS system_metrics_y%sm%sd%s PARTITION OF system_metrics FOR VALUES FROM (%L) TO (%L)',
            to_char(partition_date, 'YYYY'),
            to_char(partition_date, 'MM'),
            to_char(partition_date, 'DD'),
            partition_date,
            partition_date + INTERVAL '1 day'
        );
        partition_date := partition_date + INTERVAL '1 day';
    END LOOP;
END $$;

-- ========================================
-- INDEXES
-- ========================================

-- Users table indexes
CREATE INDEX CONCURRENTLY idx_users_username ON users(username);
CREATE INDEX CONCURRENTLY idx_users_email ON users(email);
CREATE INDEX CONCURRENTLY idx_users_role ON users(role);
CREATE INDEX CONCURRENTLY idx_users_active ON users(is_active);
CREATE INDEX CONCURRENTLY idx_users_created_at ON users(created_at);

-- Sessions table indexes
CREATE INDEX CONCURRENTLY idx_sessions_user_id ON sessions(user_id);
CREATE INDEX CONCURRENTLY idx_sessions_token_hash ON sessions(token_hash);
CREATE INDEX CONCURRENTLY idx_sessions_expires_at ON sessions(expires_at);
CREATE INDEX CONCURRENTLY idx_sessions_created_at ON sessions(created_at);

-- Clients table indexes
CREATE INDEX CONCURRENTLY idx_clients_client_id ON clients(client_id);
CREATE INDEX CONCURRENTLY idx_clients_ip_address ON clients(ip_address);
CREATE INDEX CONCURRENTLY idx_clients_status ON clients(status);
CREATE INDEX CONCURRENTLY idx_clients_country_code ON clients(country_code);
CREATE INDEX CONCURRENTLY idx_clients_last_seen_at ON clients(last_seen_at);
CREATE INDEX CONCURRENTLY idx_clients_geolocation ON clients(latitude, longitude);
CREATE INDEX CONCURRENTLY idx_clients_created_at ON clients(created_at);

-- Commands table indexes
CREATE INDEX CONCURRENTLY idx_commands_user_id ON commands(user_id);
CREATE INDEX CONCURRENTLY idx_commands_status ON commands(status);
CREATE INDEX CONCURRENTLY idx_commands_type ON commands(command_type);
CREATE INDEX CONCURRENTLY idx_commands_scheduled_at ON commands(scheduled_at);
CREATE INDEX CONCURRENTLY idx_commands_created_at ON commands(created_at);

-- Command targets table indexes
CREATE INDEX CONCURRENTLY idx_command_targets_command_id ON command_targets(command_id);
CREATE INDEX CONCURRENTLY idx_command_targets_client_id ON command_targets(client_id);
CREATE INDEX CONCURRENTLY idx_command_targets_status ON command_targets(status);
CREATE INDEX CONCURRENTLY idx_command_targets_executed_at ON command_targets(executed_at);

-- Malware templates indexes
CREATE INDEX CONCURRENTLY idx_malware_templates_platform ON malware_templates(platform);
CREATE INDEX CONCURRENTLY idx_malware_templates_language ON malware_templates(language);
CREATE INDEX CONCURRENTLY idx_malware_templates_active ON malware_templates(is_active);
CREATE INDEX CONCURRENTLY idx_malware_templates_created_by ON malware_templates(created_by);

-- Generated malware indexes
CREATE INDEX CONCURRENTLY idx_generated_malware_template_id ON generated_malware(template_id);
CREATE INDEX CONCURRENTLY idx_generated_malware_user_id ON generated_malware(user_id);
CREATE INDEX CONCURRENTLY idx_generated_malware_file_hash ON generated_malware(file_hash);
CREATE INDEX CONCURRENTLY idx_generated_malware_expires_at ON generated_malware(expires_at);

-- Audit logs indexes (partitioned table)
CREATE INDEX CONCURRENTLY idx_audit_logs_user_id ON audit_logs(user_id);
CREATE INDEX CONCURRENTLY idx_audit_logs_client_id ON audit_logs(client_id);
CREATE INDEX CONCURRENTLY idx_audit_logs_action ON audit_logs(action);
CREATE INDEX CONCURRENTLY idx_audit_logs_resource_type ON audit_logs(resource_type);
CREATE INDEX CONCURRENTLY idx_audit_logs_timestamp ON audit_logs(timestamp);
CREATE INDEX CONCURRENTLY idx_audit_logs_session_id ON audit_logs(session_id);

-- System metrics indexes (partitioned table)
CREATE INDEX CONCURRENTLY idx_system_metrics_type ON system_metrics(metric_type);
CREATE INDEX CONCURRENTLY idx_system_metrics_name ON system_metrics(metric_name);
CREATE INDEX CONCURRENTLY idx_system_metrics_timestamp ON system_metrics(timestamp);

-- Partial indexes for better performance
CREATE INDEX CONCURRENTLY idx_active_users ON users(is_active) WHERE is_active = true;
CREATE INDEX CONCURRENTLY idx_online_clients ON clients(status, last_seen_at) WHERE status = 'online';
CREATE INDEX CONCURRENTLY idx_pending_commands ON commands(status, created_at) WHERE status = 'queued';

-- Composite indexes for common query patterns
CREATE INDEX CONCURRENTLY idx_clients_location_status ON clients(country_code, status, last_seen_at);
CREATE INDEX CONCURRENTLY idx_commands_user_status_created ON commands(user_id, status, created_at);
CREATE INDEX CONCURRENTLY idx_audit_logs_user_action_timestamp ON audit_logs(user_id, action, timestamp);

COMMIT;