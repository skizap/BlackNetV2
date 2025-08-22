# BlackNET v2 Database Implementation

This directory contains the complete PostgreSQL database implementation for BlackNET v2, including schema, migrations, security functions, and monitoring tools.

## 🏗️ Architecture Overview

The database is designed with the following principles:
- **Security First**: Row Level Security (RLS), encryption, and comprehensive audit logging
- **Performance**: Advanced indexing, partitioning, and query optimization
- **Scalability**: Horizontal scaling support with read replicas
- **Maintainability**: Migration system with rollback capabilities
- **Monitoring**: Automated health checks and maintenance tasks

## 📁 Directory Structure

```
database/
├── schema.sql                    # Complete database schema
├── migration_manager.py          # Python migration management
├── config.example.json           # Configuration template
├── README.md                     # This file
├── migrations/                   # SQL migration files
│   ├── 001_initial_schema_up.sql
│   ├── 001_initial_schema_down.sql
│   └── 002_add_rls_policies_up.sql
├── functions/                    # Database functions
│   └── security_functions.sql
├── monitoring/                   # Monitoring and maintenance
│   └── maintenance.py
├── views/                        # Database views
├── tests/                        # Database tests
└── docs/                         # Additional documentation
```

## 🚀 Quick Start

### 1. Database Setup

```bash
# Create database
createdb -U postgres blacknet

# Run initial migration
python database/migration_manager.py migrate
```

### 2. Configuration

Copy and modify the configuration file:

```bash
cp database/config.example.json database/config.json
# Edit database/config.json with your settings
```

### 3. Initial Data

The migration system will create:
- Default admin user (change password immediately)
- Basic malware templates
- Required database roles and permissions

## 🔒 Security Features

### Row Level Security (RLS)
- Users can only access their own data
- Admins have elevated privileges
- Automatic policy enforcement

### Audit Logging
- All database operations logged
- Partitioned by month for performance
- Automatic cleanup of old logs

### Encryption
- Data at rest encryption
- TLS for data in transit
- Secure key management

## 📊 Database Schema

### Core Tables

| Table | Purpose | Security |
|-------|---------|----------|
| `users` | User accounts and authentication | RLS enabled |
| `sessions` | User sessions and tokens | RLS enabled |
| `clients` | Botnet client information | RLS enabled |
| `commands` | Command definitions and execution | RLS enabled |
| `command_targets` | Command-to-client mapping | RLS enabled |
| `malware_templates` | Malware generation templates | Admin only |
| `generated_malware` | Generated malware instances | RLS enabled |
| `audit_logs` | Security audit trail | Partitioned, RLS enabled |
| `system_metrics` | Performance monitoring | Partitioned, read-only |

### Partitioning Strategy

- **Audit Logs**: Partitioned by month for efficient querying
- **System Metrics**: Partitioned by day for performance
- Automatic partition creation for new time periods

### Indexing Strategy

- Primary keys on all tables
- Foreign key indexes for join performance
- Partial indexes for common query patterns
- Composite indexes for complex queries
- Geospatial indexes for location-based queries

## 🔧 Migration System

### Using the Migration Manager

```bash
# Create new migration
python database/migration_manager.py create "add_user_preferences"

# Apply pending migrations
python database/migration_manager.py migrate

# Rollback to specific version
python database/migration_manager.py rollback 001_initial_schema

# Show migration status
python database/migration_manager.py status
```

### Migration Files

Each migration consists of:
- **Up file**: SQL to apply the migration
- **Down file**: SQL to rollback the migration
- Automatic checksum verification
- Transaction safety

## 📈 Monitoring and Maintenance

### Automated Monitoring

```bash
# Run health check
python database/monitoring/maintenance.py health

# Check performance metrics
python database/monitoring/maintenance.py performance

# Run maintenance tasks
python database/monitoring/maintenance.py maintenance --full

# Check for alerts
python database/monitoring/maintenance.py alerts
```

### Scheduled Maintenance

Set up cron jobs for regular maintenance:

```bash
# Daily maintenance
0 2 * * * python database/monitoring/maintenance.py maintenance

# Health monitoring every 5 minutes
*/5 * * * * python database/monitoring/maintenance.py health > /var/log/blacknet/health.log
```

### Maintenance Tasks

- **Session Cleanup**: Remove expired sessions
- **Audit Log Rotation**: Remove logs older than 90 days
- **VACUUM ANALYZE**: Update table statistics
- **Index Rebuilding**: Rebuild unused indexes
- **Alert Monitoring**: Check for system issues

## 🔐 Security Functions

### Available Functions

- `current_user_id()`: Get current user from session context
- `log_audit_event()`: Log security events
- `validate_password_strength()`: Password validation
- `hash_password()`: Secure password hashing
- `verify_password()`: Password verification
- `create_user_session()`: Session management
- `cleanup_expired_sessions()`: Session cleanup

### Usage Examples

```sql
-- Log an audit event
SELECT log_audit_event('USER_LOGIN', 'user', user_id);

-- Validate password strength
SELECT validate_password_strength('MySecurePassword123!');

-- Create user session
SELECT create_user_session(user_id, '192.168.1.100', 'Mozilla/5.0...');
```

## 📊 Performance Optimization

### Query Optimization

- Use parameterized queries only
- Leverage database indexes
- Monitor slow queries with `pg_stat_statements`
- Regular VACUUM ANALYZE operations

### Connection Pooling

- PgBouncer for connection pooling
- Configurable pool sizes
- Connection timeout handling
- Health check integration

### Backup and Recovery

- Automated daily backups
- Point-in-time recovery capability
- Encrypted backup storage
- Regular backup verification

## 🧪 Testing

### Running Tests

```bash
# Run database tests
python -m pytest database/tests/

# Run migration tests
python database/migration_manager.py --test
```

### Test Coverage

- Schema validation
- Function testing
- Performance benchmarking
- Security policy verification
- Migration rollback testing

## 🚨 Troubleshooting

### Common Issues

1. **Migration Fails**
   - Check database permissions
   - Verify migration checksums
   - Review PostgreSQL logs

2. **Performance Issues**
   - Run `EXPLAIN ANALYZE` on slow queries
   - Check index usage with `pg_stat_user_indexes`
   - Monitor table bloat

3. **Security Alerts**
   - Review audit logs for suspicious activity
   - Check RLS policy effectiveness
   - Verify encryption settings

### Debug Mode

Enable debug logging:

```bash
export DEBUG=true
python database/monitoring/maintenance.py health
```

## 📚 Additional Resources

- [PostgreSQL Documentation](https://www.postgresql.org/docs/)
- [PgBouncer Configuration](https://pgbouncer.github.io/config.html)
- [Security Best Practices](docs/security.md)
- [Database Design Document](docs/database.md)

## 🤝 Contributing

When making database changes:

1. Create a migration file
2. Update documentation
3. Add tests if applicable
4. Test rollback functionality
5. Update this README if needed

## 📄 License

This database implementation is part of BlackNET v2. See main project license for details.