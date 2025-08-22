-- Migration: Add RLS Policies
-- Version: 002_add_rls_policies
-- Description: Implement Row Level Security policies for data access control
-- Created: 2024-01-01T00:00:00

BEGIN;

-- ========================================
-- ENABLE ROW LEVEL SECURITY
-- ========================================

-- Enable RLS on sensitive tables
ALTER TABLE users ENABLE ROW LEVEL SECURITY;
ALTER TABLE clients ENABLE ROW LEVEL SECURITY;
ALTER TABLE commands ENABLE ROW LEVEL SECURITY;
ALTER TABLE command_targets ENABLE ROW LEVEL SECURITY;
ALTER TABLE generated_malware ENABLE ROW LEVEL SECURITY;
ALTER TABLE audit_logs ENABLE ROW LEVEL SECURITY;

-- ========================================
-- ROW LEVEL SECURITY POLICIES
-- ========================================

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
-- ADDITIONAL SECURITY POLICIES
-- ========================================

-- Sessions policy - users can only see their own sessions
CREATE POLICY session_access_policy ON sessions
    FOR ALL USING (
        user_id = current_user_id() OR
        EXISTS (SELECT 1 FROM users WHERE id = current_user_id() AND role = 'admin')
    );

-- Malware templates policy - only admins can modify templates
CREATE POLICY malware_template_access_policy ON malware_templates
    FOR ALL USING (
        EXISTS (SELECT 1 FROM users WHERE id = current_user_id() AND role = 'admin')
    );

-- System metrics policy - read-only for all authenticated users
CREATE POLICY system_metrics_read_policy ON system_metrics
    FOR SELECT USING (current_user_id() IS NOT NULL);

-- ========================================
-- BYPASS POLICIES FOR SYSTEM OPERATIONS
-- ========================================

-- Create a role for system operations that can bypass RLS
CREATE ROLE blacknet_system BYPASSRLS;

-- Grant necessary permissions to system role
GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO blacknet_system;
GRANT USAGE ON ALL SEQUENCES IN SCHEMA public TO blacknet_system;

-- Note: In production, this role should be used only by trusted system processes

COMMIT;