-- BlackNET v2 PostgreSQL Database Schema
-- Version: 1.0.0
-- Description: Complete database schema with security, partitioning, and performance optimizations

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

-- ========================================
-- INITIAL PARTITIONS
-- ========================================

-- Create partitions for audit_logs (next 12 months)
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

-- Create partitions for system_metrics (next 30 days)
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

-- ========================================
-- ROW LEVEL SECURITY (RLS)
-- ========================================

-- Enable RLS on sensitive tables
ALTER TABLE users ENABLE ROW LEVEL SECURITY;
ALTER TABLE clients ENABLE ROW LEVEL SECURITY;
ALTER TABLE commands ENABLE ROW LEVEL SECURITY;
ALTER TABLE command_targets ENABLE ROW LEVEL SECURITY;
ALTER TABLE generated_malware ENABLE ROW LEVEL SECURITY;
ALTER TABLE audit_logs ENABLE ROW LEVEL SECURITY;

-- Users can only see their own data (except admins)
CREATE POLICY user_data_policy ON users
    FOR ALL USING (
        id = current_user_id() OR
        EXISTS (SELECT 1 FROM users WHERE id = current_user_id() AND role = 'admin')
    );

-- Clients policy - users can only see clients they have access to
CREATE POLICY client_access_policy ON clients
    FOR ALL USING (
        EXISTS (SELECT 1 FROM users WHERE id = current_user_id() AND role = 'admin') OR
        id IN (
            SELECT DISTINCT ct.client_id
            FROM command_targets ct
            JOIN commands c ON ct.command_id = c.id
            WHERE c.user_id = current_user_id()
        )
    );

-- Commands policy - users can only see their own commands
CREATE POLICY command_access_policy ON commands
    FOR ALL USING (
        user_id = current_user_id() OR
        EXISTS (SELECT 1 FROM users WHERE id = current_user_id() AND role = 'admin')
    );

-- Command targets policy - users can only see targets for their commands
CREATE POLICY command_target_access_policy ON command_targets
    FOR ALL USING (
        EXISTS (SELECT 1 FROM users WHERE id = current_user_id() AND role = 'admin') OR
        command_id IN (SELECT id FROM commands WHERE user_id = current_user_id())
    );

-- Generated malware policy - users can only see their own generated malware
CREATE POLICY generated_malware_access_policy ON generated_malware
    FOR ALL USING (
        user_id = current_user_id() OR
        EXISTS (SELECT 1 FROM users WHERE id = current_user_id() AND role = 'admin')
    );

-- Audit logs policy - users can only see logs related to their actions
CREATE POLICY audit_log_access_policy ON audit_logs
    FOR ALL USING (
        user_id = current_user_id() OR
        EXISTS (SELECT 1 FROM users WHERE id = current_user_id() AND role = 'admin')
    );

-- ========================================
-- SECURITY FUNCTIONS
-- ========================================

-- Function to get current user ID from session context
CREATE OR REPLACE FUNCTION current_user_id()
RETURNS UUID AS $$
BEGIN
    RETURN current_setting('app.current_user_id', true)::UUID;
EXCEPTION
    WHEN OTHERS THEN RETURN NULL;
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Function to log audit events
CREATE OR REPLACE FUNCTION log_audit_event(
    p_action VARCHAR,
    p_resource_type VARCHAR,
    p_resource_id UUID,
    p_old_values JSONB DEFAULT NULL,
    p_new_values JSONB DEFAULT NULL
) RETURNS VOID AS $$
BEGIN
    INSERT INTO audit_logs (
        user_id, action, resource_type, resource_id,
        old_values, new_values, ip_address, user_agent, session_id
    ) VALUES (
        current_user_id(),
        p_action,
        p_resource_type,
        p_resource_id,
        p_old_values,
        p_new_values,
        inet_client_addr(),
        current_setting('app.user_agent', true),
        current_setting('app.session_id', true)::UUID
    );
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Function to automatically create partitions for audit_logs
CREATE OR REPLACE FUNCTION create_audit_log_partition()
RETURNS TRIGGER AS $$
DECLARE
    partition_name TEXT;
    partition_date DATE;
BEGIN
    partition_date := date_trunc('month', NEW.timestamp);
    partition_name := 'audit_logs_y' || to_char(partition_date, 'YYYY') || 'm' || to_char(partition_date, 'MM');

    -- Create partition if it doesn't exist
    IF NOT EXISTS (SELECT 1 FROM information_schema.tables WHERE table_name = partition_name) THEN
        EXECUTE format(
            'CREATE TABLE IF NOT EXISTS %I PARTITION OF audit_logs FOR VALUES FROM (%L) TO (%L)',
            partition_name,
            partition_date,
            partition_date + INTERVAL '1 month'
        );
    END IF;

    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

-- Function to automatically create partitions for system_metrics
CREATE OR REPLACE FUNCTION create_system_metrics_partition()
RETURNS TRIGGER AS $$
DECLARE
    partition_name TEXT;
    partition_date DATE;
BEGIN
    partition_date := date_trunc('day', NEW.timestamp);
    partition_name := 'system_metrics_y' || to_char(partition_date, 'YYYY') || 'm' || to_char(partition_date, 'MM') || 'd' || to_char(partition_date, 'DD');

    -- Create partition if it doesn't exist
    IF NOT EXISTS (SELECT 1 FROM information_schema.tables WHERE table_name = partition_name) THEN
        EXECUTE format(
            'CREATE TABLE IF NOT EXISTS %I PARTITION OF system_metrics FOR VALUES FROM (%L) TO (%L)',
            partition_name,
            partition_date,
            partition_date + INTERVAL '1 day'
        );
    END IF;

    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

-- ========================================
-- TRIGGERS
-- ========================================

-- Trigger to automatically create audit log partitions
CREATE TRIGGER audit_logs_partition_trigger
    BEFORE INSERT ON audit_logs
    FOR EACH ROW
    EXECUTE FUNCTION create_audit_log_partition();

-- Trigger to automatically create system metrics partitions
CREATE TRIGGER system_metrics_partition_trigger
    BEFORE INSERT ON system_metrics
    FOR EACH ROW
    EXECUTE FUNCTION create_system_metrics_partition();

-- Trigger to update updated_at timestamp
CREATE OR REPLACE FUNCTION update_updated_at_column()
RETURNS TRIGGER AS $$
BEGIN
    NEW.updated_at = CURRENT_TIMESTAMP;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

-- Apply updated_at trigger to relevant tables
CREATE TRIGGER update_users_updated_at BEFORE UPDATE ON users FOR EACH ROW EXECUTE FUNCTION update_updated_at_column();
CREATE TRIGGER update_clients_updated_at BEFORE UPDATE ON clients FOR EACH ROW EXECUTE FUNCTION update_updated_at_column();
CREATE TRIGGER update_commands_updated_at BEFORE UPDATE ON commands FOR EACH ROW EXECUTE FUNCTION update_updated_at_column();
CREATE TRIGGER update_command_targets_updated_at BEFORE UPDATE ON command_targets FOR EACH ROW EXECUTE FUNCTION update_updated_at_column();
CREATE TRIGGER update_malware_templates_updated_at BEFORE UPDATE ON malware_templates FOR EACH ROW EXECUTE FUNCTION update_updated_at_column();

-- ========================================
-- VIEWS
-- ========================================

-- View for active clients with location data
CREATE VIEW active_clients AS
SELECT
    c.id,
    c.client_id,
    c.hostname,
    c.ip_address,
    c.operating_system,
    c.country_code,
    c.city,
    c.latitude,
    c.longitude,
    c.status,
    c.last_seen_at,
    c.first_seen_at,
    EXTRACT(EPOCH FROM (NOW() - c.last_seen_at)) / 60 AS minutes_since_last_seen
FROM clients c
WHERE c.deleted_at IS NULL
    AND c.status = 'online'
    AND c.last_seen_at > NOW() - INTERVAL '5 minutes';

-- View for command execution statistics
CREATE VIEW command_execution_stats AS
SELECT
    c.user_id,
    u.username,
    COUNT(*) as total_commands,
    COUNT(CASE WHEN c.status = 'completed' THEN 1 END) as completed_commands,
    COUNT(CASE WHEN c.status = 'failed' THEN 1 END) as failed_commands,
    AVG(ct.execution_time_ms) as avg_execution_time,
    MIN(c.created_at) as first_command_date,
    MAX(c.created_at) as last_command_date
FROM commands c
JOIN users u ON c.user_id = u.id
LEFT JOIN command_targets ct ON c.id = ct.command_id
GROUP BY c.user_id, u.username;

-- View for system health metrics
CREATE VIEW system_health AS
SELECT
    'total_users' as metric,
    COUNT(*) as value
FROM users
WHERE is_active = true
UNION ALL
SELECT
    'active_clients' as metric,
    COUNT(*) as value
FROM clients
WHERE status = 'online'
    AND last_seen_at > NOW() - INTERVAL '5 minutes'
UNION ALL
SELECT
    'pending_commands' as metric,
    COUNT(*) as value
FROM commands
WHERE status = 'queued'
UNION ALL
SELECT
    'failed_commands_24h' as metric,
    COUNT(*) as value
FROM commands
WHERE status = 'failed'
    AND created_at > NOW() - INTERVAL '24 hours';

-- ========================================
-- CONSTRAINTS AND VALIDATION
-- ========================================

-- Add check constraints for data validation
ALTER TABLE users
ADD CONSTRAINT users_email_format CHECK (email ~* '^[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}$');

ALTER TABLE clients
ADD CONSTRAINT clients_ip_format CHECK (ip_address << '255.255.255.255/0'::inet);

-- Add foreign key constraints with cascade deletes where appropriate
-- (Already defined in table creation, but ensuring they're properly set)

-- ========================================
-- PERFORMANCE OPTIMIZATION
-- ========================================

-- Create partial indexes for better performance
CREATE INDEX CONCURRENTLY idx_active_users ON users(is_active) WHERE is_active = true;
CREATE INDEX CONCURRENTLY idx_online_clients ON clients(status, last_seen_at) WHERE status = 'online';
CREATE INDEX CONCURRENTLY idx_pending_commands ON commands(status, created_at) WHERE status = 'queued';

-- Create composite indexes for common query patterns
CREATE INDEX CONCURRENTLY idx_clients_location_status ON clients(country_code, status, last_seen_at);
CREATE INDEX CONCURRENTLY idx_commands_user_status_created ON commands(user_id, status, created_at);
CREATE INDEX CONCURRENTLY idx_audit_logs_user_action_timestamp ON audit_logs(user_id, action, timestamp);

-- ========================================
-- DATABASE CONFIGURATION
-- ========================================

-- Set up database configuration for security and performance
ALTER DATABASE blacknet SET timezone = 'UTC';
ALTER DATABASE blacknet SET work_mem = '64MB';
ALTER DATABASE blacknet SET shared_preload_libraries = 'pg_stat_statements';
ALTER DATABASE blacknet SET log_statement = 'ddl';
ALTER DATABASE blacknet SET log_line_prefix = '%t [%p-%l] %q%u@%d ';

-- ========================================
-- GRANTS AND PERMISSIONS
-- ========================================

-- Create roles for different access levels
CREATE ROLE blacknet_readonly;
CREATE ROLE blacknet_readwrite;
CREATE ROLE blacknet_admin;

-- Grant permissions
GRANT CONNECT ON DATABASE blacknet TO blacknet_readonly, blacknet_readwrite, blacknet_admin;
GRANT USAGE ON SCHEMA public TO blacknet_readonly, blacknet_readwrite, blacknet_admin;

-- Read-only permissions
GRANT SELECT ON ALL TABLES IN SCHEMA public TO blacknet_readonly;

-- Read-write permissions
GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO blacknet_readwrite;
GRANT USAGE ON ALL SEQUENCES IN SCHEMA public TO blacknet_readwrite;

-- Admin permissions
GRANT ALL PRIVILEGES ON ALL TABLES IN SCHEMA public TO blacknet_admin;
GRANT ALL PRIVILEGES ON ALL SEQUENCES IN SCHEMA public TO blacknet_admin;

-- ========================================
-- COMMENTS
-- ========================================

COMMENT ON DATABASE blacknet IS 'BlackNET v2 botnet management and analysis platform';
COMMENT ON TABLE users IS 'User accounts with role-based access control';
COMMENT ON TABLE clients IS 'Botnet client information and status';
COMMENT ON TABLE commands IS 'Command definitions and execution tracking';
COMMENT ON TABLE audit_logs IS 'Security audit trail for all system activities';
COMMENT ON TABLE system_metrics IS 'Performance and health monitoring metrics';

-- ========================================
-- INITIAL DATA
-- ========================================

-- Create default admin user (password should be changed immediately)
-- Password hash for 'ChangeMe123!' - this is for demonstration only
INSERT INTO users (username, email, password_hash, salt, role, is_verified)
VALUES (
    'admin',
    'admin@blacknet.local',
    '$argon2id$v=19$m=65536,t=3,p=4$dummy$salt$dummy$hash',
    'dummy_salt',
    'admin',
    true
);

-- Create initial malware templates
INSERT INTO malware_templates (name, description, platform, language, template_data, version, created_by)
SELECT
    'Basic Python Bot',
    'Simple Python botnet client for educational purposes',
    'linux',
    'python',
    '{
        "code": "# Basic bot template\n# Educational purposes only\nprint(\"Bot initialized\")",
        "requirements": ["requests", "psutil"],
        "config": {
            "server_url": "https://blacknet.local",
            "heartbeat_interval": 30
        }
    }'::jsonb,
    '1.0.0',
    id
FROM users WHERE username = 'admin' LIMIT 1;

-- ========================================
-- END OF SCHEMA
-- ========================================

-- Display completion message
DO $$
BEGIN
    RAISE NOTICE 'BlackNET v2 database schema created successfully!';
    RAISE NOTICE 'Next steps:';
    RAISE NOTICE '1. Update admin password';
    RAISE NOTICE '2. Configure connection pooling';
    RAISE NOTICE '3. Set up automated backups';
    RAISE NOTICE '4. Configure monitoring';
END $$;