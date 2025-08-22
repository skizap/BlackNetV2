-- Rollback for: Initial Schema
-- Version: 001_initial_schema
-- Description: Remove all tables, indexes, and extensions created in the initial schema

BEGIN;

-- Drop tables in reverse order of dependencies
DROP TABLE IF EXISTS generated_malware CASCADE;
DROP TABLE IF EXISTS malware_templates CASCADE;
DROP TABLE IF EXISTS command_targets CASCADE;
DROP TABLE IF EXISTS commands CASCADE;
DROP TABLE IF EXISTS clients CASCADE;
DROP TABLE IF EXISTS sessions CASCADE;
DROP TABLE IF EXISTS users CASCADE;

-- Drop partitioned tables
DROP TABLE IF EXISTS audit_logs CASCADE;
DROP TABLE IF EXISTS system_metrics CASCADE;

-- Drop any remaining partitions (they will be dropped with parent tables)
DO $$
DECLARE
    partition_name TEXT;
BEGIN
    -- Drop audit log partitions
    FOR partition_name IN
        SELECT tablename
        FROM pg_tables
        WHERE tablename LIKE 'audit_logs_y%sm%s'
    LOOP
        EXECUTE format('DROP TABLE IF EXISTS %I CASCADE', partition_name);
    END LOOP;

    -- Drop system metrics partitions
    FOR partition_name IN
        SELECT tablename
        FROM pg_tables
        WHERE tablename LIKE 'system_metrics_y%sm%sd%s'
    LOOP
        EXECUTE format('DROP TABLE IF EXISTS %I CASCADE', partition_name);
    END LOOP;
END $$;

-- Drop extensions (be careful with this in production)
-- DROP EXTENSION IF EXISTS "pg_stat_statements";
-- DROP EXTENSION IF EXISTS "pgcrypto";
-- DROP EXTENSION IF EXISTS "uuid-ossp";

COMMIT;