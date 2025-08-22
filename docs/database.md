# BlackNET v2 Database Design

## 📋 Overview

BlackNET v2 uses PostgreSQL as the primary database with a well-normalized schema designed for security, performance, and scalability. The database is designed to handle high-volume botnet operations while maintaining data integrity and audit trails.

## 🏗️ Database Architecture

### Database Configuration
- **Engine**: PostgreSQL 15+
- **Charset**: UTF-8
- **Collation**: en_US.UTF-8
- **Connection Pooling**: PgBouncer
- **Replication**: Master-Slave with read replicas
- **Backup**: Automated daily backups with point-in-time recovery

### Security Features
- **Encryption**: Transparent Data Encryption (TDE)
- **Access Control**: Role-based access with least privilege
- **Audit Logging**: All database operations logged
- **Connection Security**: SSL/TLS required
- **Data Masking**: Sensitive data masked in logs

## 📊 Schema Design

### Core Tables

#### 1. Users Table
```sql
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
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP
);

-- Indexes
CREATE INDEX idx_users_username ON users(username);
CREATE INDEX idx_users_email ON users(email);
CREATE INDEX idx_users_role ON users(role);
CREATE INDEX idx_users_active ON users(is_active);
```

#### 2. Sessions Table
```sql
CREATE TABLE sessions (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    user_id UUID NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    token_hash VARCHAR(255) NOT NULL,
    ip_address INET NOT NULL,
    user_agent TEXT,
    expires_at TIMESTAMP NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    revoked_at TIMESTAMP,
    revoked_by UUID REFERENCES users(id)
);

-- Indexes
CREATE INDEX idx_sessions_user_id ON sessions(user_id);
CREATE INDEX idx_sessions_token_hash ON sessions(token_hash);
CREATE INDEX idx_sessions_expires_at ON sessions(expires_at);
```

#### 3. Clients Table
```sql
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

-- Indexes
CREATE INDEX idx_clients_client_id ON clients(client_id);
CREATE INDEX idx_clients_ip_address ON clients(ip_address);
CREATE INDEX idx_clients_status ON clients(status);
CREATE INDEX idx_clients_country_code ON clients(country_code);
CREATE INDEX idx_clients_last_seen_at ON clients(last_seen_at);
CREATE INDEX idx_clients_geolocation ON clients(latitude, longitude);
```

#### 4. Commands Table
```sql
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

-- Indexes
CREATE INDEX idx_commands_user_id ON commands(user_id);
CREATE INDEX idx_commands_status ON commands(status);
CREATE INDEX idx_commands_type ON commands(command_type);
CREATE INDEX idx_commands_scheduled_at ON commands(scheduled_at);
CREATE INDEX idx_commands_created_at ON commands(created_at);
```

#### 5. Command Targets Table
```sql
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

-- Indexes
CREATE INDEX idx_command_targets_command_id ON command_targets(command_id);
CREATE INDEX idx_command_targets_client_id ON command_targets(client_id);
CREATE INDEX idx_command_targets_status ON command_targets(status);
```

#### 6. Malware Templates Table
```sql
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

-- Indexes
CREATE INDEX idx_malware_templates_platform ON malware_templates(platform);
CREATE INDEX idx_malware_templates_language ON malware_templates(language);
CREATE INDEX idx_malware_templates_active ON malware_templates(is_active);
```

#### 7. Generated Malware Table
```sql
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

-- Indexes
CREATE INDEX idx_generated_malware_template_id ON generated_malware(template_id);
CREATE INDEX idx_generated_malware_user_id ON generated_malware(user_id);
CREATE INDEX idx_generated_malware_file_hash ON generated_malware(file_hash);
CREATE INDEX idx_generated_malware_expires_at ON generated_malware(expires_at);
```

#### 8. Audit Logs Table
```sql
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

-- Indexes
CREATE INDEX idx_audit_logs_user_id ON audit_logs(user_id);
CREATE INDEX idx_audit_logs_client_id ON audit_logs(client_id);
CREATE INDEX idx_audit_logs_action ON audit_logs(action);
CREATE INDEX idx_audit_logs_resource_type ON audit_logs(resource_type);
CREATE INDEX idx_audit_logs_timestamp ON audit_logs(timestamp);
CREATE INDEX idx_audit_logs_session_id ON audit_logs(session_id);

-- Partition by month
CREATE TABLE audit_logs_y2024m01 PARTITION OF audit_logs
    FOR VALUES FROM ('2024-01-01') TO ('2024-02-01');
-- ... additional partitions
```

#### 9. System Metrics Table
```sql
CREATE TABLE system_metrics (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    metric_type VARCHAR(50) NOT NULL,
    metric_name VARCHAR(100) NOT NULL,
    value DECIMAL(15,6) NOT NULL,
    labels JSONB,
    timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) PARTITION BY RANGE (timestamp);

-- Indexes
CREATE INDEX idx_system_metrics_type ON system_metrics(metric_type);
CREATE INDEX idx_system_metrics_name ON system_metrics(metric_name);
CREATE INDEX idx_system_metrics_timestamp ON system_metrics(timestamp);

-- Partition by day
CREATE TABLE system_metrics_y2024m01d01 PARTITION OF system_metrics
    FOR VALUES FROM ('2024-01-01') TO ('2024-01-02');
```

## 🔗 Relationships and Constraints

### Foreign Key Relationships
- `sessions.user_id` → `users.id`
- `commands.user_id` → `users.id`
- `command_targets.command_id` → `commands.id`
- `command_targets.client_id` → `clients.id`
- `generated_malware.template_id` → `malware_templates.id`
- `generated_malware.user_id` → `users.id`
- `audit_logs.user_id` → `users.id`
- `audit_logs.client_id` → `clients.id`
- `audit_logs.session_id` → `sessions.id`

### Check Constraints
- User roles limited to: 'admin', 'analyst', 'user'
- Client status limited to: 'online', 'offline', 'suspended'
- Command status limited to: 'queued', 'executing', 'completed', 'failed', 'cancelled'
- Platform limited to: 'windows', 'linux', 'macos'
- Language limited to: 'python', 'c', 'go', 'rust'

## 🔒 Security Views and Functions

### Row Level Security (RLS)
```sql
-- Enable RLS on sensitive tables
ALTER TABLE users ENABLE ROW LEVEL SECURITY;
ALTER TABLE clients ENABLE ROW LEVEL SECURITY;
ALTER TABLE commands ENABLE ROW LEVEL SECURITY;

-- Users can only see their own data (except admins)
CREATE POLICY user_data_policy ON users
    FOR ALL USING (
        id = current_user_id() OR
        EXISTS (SELECT 1 FROM users WHERE id = current_user_id() AND role = 'admin')
    );
```

### Security Functions
```sql
-- Function to get current user ID from JWT
CREATE OR REPLACE FUNCTION current_user_id()
RETURNS UUID AS $$
BEGIN
    RETURN current_setting('app.current_user_id')::UUID;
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
```

## 📈 Performance Optimization

### Partitioning Strategy
- **Audit Logs**: Partitioned by month
- **System Metrics**: Partitioned by day
- **Command Results**: Partitioned by month

### Indexing Strategy
- **Primary Keys**: All tables have UUID primary keys
- **Foreign Keys**: Indexed for join performance
- **Frequently Queried Columns**: Status, timestamps, user/client IDs
- **Geospatial**: Latitude/longitude for location-based queries
- **Partial Indexes**: For active records only

### Query Optimization
```sql
-- Example of optimized query with proper indexing
SELECT c.id, c.client_id, c.ip_address, c.status, c.last_seen_at
FROM clients c
WHERE c.status = 'online'
  AND c.last_seen_at > NOW() - INTERVAL '5 minutes'
  AND c.country_code = 'US'
ORDER BY c.last_seen_at DESC
LIMIT 100;
```

## 🔄 Data Migration Strategy

### Migration Files Structure
```
migrations/
├── 001_initial_schema.sql
├── 002_add_audit_logging.sql
├── 003_add_partitioning.sql
├── 004_add_rls_policies.sql
├── 005_add_performance_indexes.sql
└── 006_seed_initial_data.sql
```

### Migration Example
```sql
-- Migration: Add malware templates table
BEGIN;

CREATE TABLE malware_templates (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    name VARCHAR(100) NOT NULL,
    description TEXT,
    platform VARCHAR(20) NOT NULL,
    language VARCHAR(20) NOT NULL,
    template_data JSONB NOT NULL,
    version VARCHAR(20) NOT NULL,
    is_active BOOLEAN DEFAULT true,
    created_by UUID NOT NULL REFERENCES users(id),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX CONCURRENTLY idx_malware_templates_platform ON malware_templates(platform);
CREATE INDEX CONCURRENTLY idx_malware_templates_language ON malware_templates(language);

-- Insert initial templates
INSERT INTO malware_templates (name, description, platform, language, template_data, version, created_by)
SELECT 'Basic Python Bot', 'Simple Python botnet client', 'linux', 'python',
       '{"code": "..."}'::jsonb, '1.0.0', id
FROM users WHERE username = 'admin' LIMIT 1;

COMMIT;
```

## 📊 Monitoring and Maintenance

### Database Monitoring
- **Connection Pool**: Monitor active/idle connections
- **Query Performance**: Track slow queries (>100ms)
- **Storage Usage**: Monitor table/index sizes
- **Replication Lag**: Monitor replica synchronization
- **Backup Status**: Automated backup verification

### Maintenance Tasks
```sql
-- Archive old audit logs (older than 1 year)
DELETE FROM audit_logs WHERE timestamp < NOW() - INTERVAL '1 year';

-- Reindex tables periodically
REINDEX TABLE CONCURRENTLY clients;
REINDEX TABLE CONCURRENTLY commands;

-- Vacuum analyze for statistics
VACUUM ANALYZE clients, commands, command_targets;

-- Update table statistics
ANALYZE clients, commands, command_targets;
```

## 🔒 Backup and Recovery

### Backup Strategy
- **Full Backup**: Daily at 2 AM
- **Incremental Backup**: Every 6 hours
- **Point-in-Time Recovery**: Enabled
- **Retention**: 30 days for daily, 7 days for hourly

### Recovery Procedures
1. **Point-in-Time Recovery**:
   ```bash
   pg_restore -d blacknet_db -t audit_logs_y2024m01 backup.sql
   ```

2. **Table Recovery**:
   ```sql
   -- Restore specific table from backup
   CREATE TABLE clients_backup AS
   SELECT * FROM clients
   WHERE created_at >= '2024-01-01'
     AND created_at < '2024-01-02';
   ```

This database design provides a robust, secure, and scalable foundation for the BlackNET v2 platform while maintaining educational value and operational security.