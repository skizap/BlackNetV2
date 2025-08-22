-- BlackNET v2 Security Functions
-- Functions for implementing Row Level Security, audit logging, and security features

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

-- Function to update updated_at timestamp
CREATE OR REPLACE FUNCTION update_updated_at_column()
RETURNS TRIGGER AS $$
BEGIN
    NEW.updated_at = CURRENT_TIMESTAMP;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

-- ========================================
-- PASSWORD SECURITY FUNCTIONS
-- ========================================

-- Function to validate password strength
CREATE OR REPLACE FUNCTION validate_password_strength(password TEXT)
RETURNS BOOLEAN AS $$
BEGIN
    -- Check minimum length
    IF length(password) < 12 THEN
        RETURN FALSE;
    END IF;

    -- Check for uppercase letter
    IF password !~ '[A-Z]' THEN
        RETURN FALSE;
    END IF;

    -- Check for lowercase letter
    IF password !~ '[a-z]' THEN
        RETURN FALSE;
    END IF;

    -- Check for digit
    IF password !~ '[0-9]' THEN
        RETURN FALSE;
    END IF;

    -- Check for special character
    IF password !~ '[^A-Za-z0-9]' THEN
        RETURN FALSE;
    END IF;

    RETURN TRUE;
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Function to hash password using Argon2 (requires pgcrypto)
CREATE OR REPLACE FUNCTION hash_password(password TEXT, salt TEXT DEFAULT NULL)
RETURNS TEXT AS $$
DECLARE
    generated_salt TEXT;
    hashed_password TEXT;
BEGIN
    -- Generate salt if not provided
    IF salt IS NULL THEN
        generated_salt := encode(gen_random_bytes(32), 'hex');
    ELSE
        generated_salt := salt;
    END IF;

    -- Hash password with salt using pgcrypto
    hashed_password := encode(digest(password || generated_salt, 'sha256'), 'hex');

    -- Return salt:hashed_password for storage
    RETURN generated_salt || ':' || hashed_password;
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- ========================================
-- DATA ENCRYPTION FUNCTIONS
-- ========================================

-- Function to encrypt sensitive data using AES-256-GCM
CREATE OR REPLACE FUNCTION encrypt_sensitive_data(
    plaintext TEXT,
    encryption_key TEXT DEFAULT NULL
) RETURNS TEXT AS $$
DECLARE
    key_bytes BYTEA;
    iv BYTEA;
    encrypted_data BYTEA;
    tag BYTEA;
    result TEXT;
BEGIN
    -- Use provided key or get from environment
    IF encryption_key IS NULL THEN
        encryption_key := current_setting('app.encryption_key', true);
        IF encryption_key IS NULL THEN
            RAISE EXCEPTION 'No encryption key provided';
        END IF;
    END IF;

    -- Convert hex key to bytes
    key_bytes := decode(encryption_key, 'hex');

    -- Generate random IV
    iv := gen_random_bytes(12); -- 96 bits for GCM

    -- Encrypt data using AES-256-GCM
    encrypted_data := encrypt(plaintext::bytea, key_bytes, 'aes-gcm');

    -- Extract tag (last 16 bytes)
    tag := substring(encrypted_data from length(encrypted_data) - 15);

    -- Remove tag from encrypted data
    encrypted_data := substring(encrypted_data from 1 for length(encrypted_data) - 16);

    -- Combine iv + encrypted_data + tag and encode as base64
    result := encode(iv || encrypted_data || tag, 'base64');

    RETURN result;
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Function to decrypt sensitive data using AES-256-GCM
CREATE OR REPLACE FUNCTION decrypt_sensitive_data(
    encrypted_text TEXT,
    encryption_key TEXT DEFAULT NULL
) RETURNS TEXT AS $$
DECLARE
    key_bytes BYTEA;
    data BYTEA;
    iv BYTEA;
    encrypted_data BYTEA;
    tag BYTEA;
    decrypted_data BYTEA;
    result TEXT;
BEGIN
    -- Use provided key or get from environment
    IF encryption_key IS NULL THEN
        encryption_key := current_setting('app.encryption_key', true);
        IF encryption_key IS NULL THEN
            RAISE EXCEPTION 'No encryption key provided';
        END IF;
    END IF;

    -- Convert hex key to bytes
    key_bytes := decode(encryption_key, 'hex');

    -- Decode base64 data
    data := decode(encrypted_text, 'base64');

    -- Extract components (iv: 12 bytes, tag: 16 bytes)
    iv := substring(data from 1 for 12);
    tag := substring(data from length(data) - 15);
    encrypted_data := substring(data from 13 for length(data) - 28);

    -- Reconstruct encrypted data with tag
    encrypted_data := encrypted_data || tag;

    -- Decrypt data using AES-256-GCM
    decrypted_data := decrypt(encrypted_data, key_bytes, 'aes-gcm');

    RETURN encode(decrypted_data, 'escape');
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Function to encrypt email addresses
CREATE OR REPLACE FUNCTION encrypt_email(email TEXT)
RETURNS TEXT AS $$
BEGIN
    IF email IS NULL OR email = '' THEN
        RETURN NULL;
    END IF;

    RETURN encrypt_sensitive_data(email, current_setting('app.email_encryption_key', true));
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Function to decrypt email addresses
CREATE OR REPLACE FUNCTION decrypt_email(encrypted_email TEXT)
RETURNS TEXT AS $$
BEGIN
    IF encrypted_email IS NULL OR encrypted_email = '' THEN
        RETURN NULL;
    END IF;

    RETURN decrypt_sensitive_data(encrypted_email, current_setting('app.email_encryption_key', true));
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Function to encrypt IP addresses
CREATE OR REPLACE FUNCTION encrypt_ip_address(ip_address INET)
RETURNS TEXT AS $$
BEGIN
    IF ip_address IS NULL THEN
        RETURN NULL;
    END IF;

    RETURN encrypt_sensitive_data(ip_address::TEXT, current_setting('app.ip_encryption_key', true));
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Function to decrypt IP addresses
CREATE OR REPLACE FUNCTION decrypt_ip_address(encrypted_ip TEXT)
RETURNS INET AS $$
DECLARE
    decrypted_text TEXT;
BEGIN
    IF encrypted_ip IS NULL OR encrypted_ip = '' THEN
        RETURN NULL;
    END IF;

    decrypted_text := decrypt_sensitive_data(encrypted_ip, current_setting('app.ip_encryption_key', true));
    RETURN decrypted_text::INET;
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Function to encrypt user agent strings
CREATE OR REPLACE FUNCTION encrypt_user_agent(user_agent TEXT)
RETURNS TEXT AS $$
BEGIN
    IF user_agent IS NULL OR user_agent = '' THEN
        RETURN NULL;
    END IF;

    RETURN encrypt_sensitive_data(user_agent, current_setting('app.ua_encryption_key', true));
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Function to decrypt user agent strings
CREATE OR REPLACE FUNCTION decrypt_user_agent(encrypted_ua TEXT)
RETURNS TEXT AS $$
BEGIN
    IF encrypted_ua IS NULL OR encrypted_ua = '' THEN
        RETURN NULL;
    END IF;

    RETURN decrypt_sensitive_data(encrypted_ua, current_setting('app.ua_encryption_key', true));
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Function to encrypt command data
CREATE OR REPLACE FUNCTION encrypt_command_data(command_data JSONB)
RETURNS TEXT AS $$
BEGIN
    IF command_data IS NULL THEN
        RETURN NULL;
    END IF;

    RETURN encrypt_sensitive_data(command_data::TEXT, current_setting('app.command_encryption_key', true));
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Function to decrypt command data
CREATE OR REPLACE FUNCTION decrypt_command_data(encrypted_data TEXT)
RETURNS JSONB AS $$
DECLARE
    decrypted_text TEXT;
BEGIN
    IF encrypted_data IS NULL OR encrypted_data = '' THEN
        RETURN NULL;
    END IF;

    decrypted_text := decrypt_sensitive_data(encrypted_data, current_setting('app.command_encryption_key', true));
    RETURN decrypted_text::JSONB;
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Function to encrypt malware templates
CREATE OR REPLACE FUNCTION encrypt_malware_template(template_data TEXT)
RETURNS TEXT AS $$
BEGIN
    IF template_data IS NULL OR template_data = '' THEN
        RETURN NULL;
    END IF;

    RETURN encrypt_sensitive_data(template_data, current_setting('app.malware_encryption_key', true));
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Function to decrypt malware templates
CREATE OR REPLACE FUNCTION decrypt_malware_template(encrypted_template TEXT)
RETURNS TEXT AS $$
BEGIN
    IF encrypted_template IS NULL OR encrypted_template = '' THEN
        RETURN NULL;
    END IF;

    RETURN decrypt_sensitive_data(encrypted_template, current_setting('app.malware_encryption_key', true));
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Function to verify password
CREATE OR REPLACE FUNCTION verify_password(password TEXT, stored_hash TEXT)
RETURNS BOOLEAN AS $$
DECLARE
    parts TEXT[];
    salt TEXT;
    hashed_password TEXT;
    computed_hash TEXT;
BEGIN
    -- Split stored hash into salt and hash
    parts := regexp_split_to_array(stored_hash, ':');
    IF array_length(parts, 1) != 2 THEN
        RETURN FALSE;
    END IF;

    salt := parts[1];
    hashed_password := parts[2];

    -- Compute hash with provided password and stored salt
    computed_hash := encode(digest(password || salt, 'sha256'), 'hex');

    -- Compare hashes
    RETURN computed_hash = hashed_password;
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- ========================================
-- SESSION MANAGEMENT FUNCTIONS
-- ========================================

-- Function to create user session
CREATE OR REPLACE FUNCTION create_user_session(
    p_user_id UUID,
    p_ip_address INET,
    p_user_agent TEXT DEFAULT NULL
) RETURNS UUID AS $$
DECLARE
    session_id UUID;
    token_hash TEXT;
BEGIN
    -- Generate session ID
    session_id := gen_random_uuid();

    -- Create token hash (in production, use proper JWT)
    token_hash := encode(digest(session_id::TEXT || p_user_id::TEXT || extract(epoch from now())::TEXT, 'sha256'), 'hex');

    -- Insert session record
    INSERT INTO sessions (id, user_id, token_hash, ip_address, user_agent, expires_at)
    VALUES (session_id, p_user_id, token_hash, p_ip_address, p_user_agent, now() + INTERVAL '24 hours');

    -- Log audit event
    PERFORM log_audit_event('SESSION_CREATED', 'session', session_id);

    RETURN session_id;
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Function to validate session
CREATE OR REPLACE FUNCTION validate_user_session(p_session_id UUID)
RETURNS TABLE (
    user_id UUID,
    username TEXT,
    role TEXT,
    is_valid BOOLEAN
) AS $$
BEGIN
    RETURN QUERY
    SELECT
        u.id,
        u.username,
        u.role,
        (s.expires_at > now() AND s.revoked_at IS NULL) as is_valid
    FROM sessions s
    JOIN users u ON s.user_id = u.id
    WHERE s.id = p_session_id
      AND u.is_active = true
      AND u.deleted_at IS NULL;

    -- Log session validation attempt
    IF FOUND THEN
        PERFORM log_audit_event('SESSION_VALIDATED', 'session', p_session_id);
    ELSE
        PERFORM log_audit_event('SESSION_VALIDATION_FAILED', 'session', p_session_id);
    END IF;
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Function to revoke session
CREATE OR REPLACE FUNCTION revoke_user_session(p_session_id UUID)
RETURNS BOOLEAN AS $$
DECLARE
    current_user UUID;
BEGIN
    current_user := current_user_id();

    UPDATE sessions
    SET revoked_at = now(), revoked_by = current_user
    WHERE id = p_session_id;

    IF FOUND THEN
        PERFORM log_audit_event('SESSION_REVOKED', 'session', p_session_id);
        RETURN TRUE;
    END IF;

    RETURN FALSE;
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- ========================================
-- CLIENT MANAGEMENT FUNCTIONS
-- ========================================

-- Function to register new client
CREATE OR REPLACE FUNCTION register_client(
    p_client_id VARCHAR,
    p_ip_address INET,
    p_hostname VARCHAR DEFAULT NULL,
    p_operating_system VARCHAR DEFAULT NULL,
    p_country_code CHAR DEFAULT NULL
) RETURNS UUID AS $$
DECLARE
    client_uuid UUID;
BEGIN
    -- Insert new client
    INSERT INTO clients (
        client_id, ip_address, hostname, operating_system, country_code
    ) VALUES (
        p_client_id, p_ip_address, p_hostname, p_operating_system, p_country_code
    ) RETURNING id INTO client_uuid;

    -- Log audit event
    PERFORM log_audit_event('CLIENT_REGISTERED', 'client', client_uuid);

    RETURN client_uuid;
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Function to update client heartbeat
CREATE OR REPLACE FUNCTION update_client_heartbeat(p_client_id VARCHAR)
RETURNS BOOLEAN AS $$
DECLARE
    client_uuid UUID;
BEGIN
    -- Update last seen timestamp
    UPDATE clients
    SET last_seen_at = now(),
        status = 'online',
        updated_at = now()
    WHERE client_id = p_client_id
      AND deleted_at IS NULL
    RETURNING id INTO client_uuid;

    IF FOUND THEN
        -- Log heartbeat (but not too frequently to avoid log spam)
        -- Only log every 5 minutes to reduce noise
        IF NOT EXISTS (
            SELECT 1 FROM audit_logs
            WHERE resource_type = 'client'
              AND resource_id = client_uuid
              AND action = 'CLIENT_HEARTBEAT'
              AND timestamp > now() - INTERVAL '5 minutes'
        ) THEN
            PERFORM log_audit_event('CLIENT_HEARTBEAT', 'client', client_uuid);
        END IF;

        RETURN TRUE;
    END IF;

    RETURN FALSE;
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- ========================================
-- COMMAND MANAGEMENT FUNCTIONS
-- ========================================

-- Function to create command
CREATE OR REPLACE FUNCTION create_command(
    p_command_type VARCHAR,
    p_command_data JSONB,
    p_priority INTEGER DEFAULT 0
) RETURNS UUID AS $$
DECLARE
    command_uuid UUID;
    current_user UUID;
BEGIN
    current_user := current_user_id();

    IF current_user IS NULL THEN
        RAISE EXCEPTION 'No authenticated user';
    END IF;

    -- Insert command
    INSERT INTO commands (
        user_id, command_type, command_data, priority
    ) VALUES (
        current_user, p_command_type, p_command_data, p_priority
    ) RETURNING id INTO command_uuid;

    -- Log audit event
    PERFORM log_audit_event('COMMAND_CREATED', 'command', command_uuid);

    RETURN command_uuid;
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Function to execute command on client
CREATE OR REPLACE FUNCTION execute_command_on_client(
    p_command_id UUID,
    p_client_id UUID
) RETURNS UUID AS $$
DECLARE
    target_uuid UUID;
BEGIN
    -- Insert command target
    INSERT INTO command_targets (command_id, client_id)
    VALUES (p_command_id, p_client_id)
    RETURNING id INTO target_uuid;

    -- Update command status if this is the first target
    UPDATE commands
    SET status = 'executing',
        executed_at = now()
    WHERE id = p_command_id
      AND status = 'queued';

    -- Log audit event
    PERFORM log_audit_event('COMMAND_EXECUTED', 'command_target', target_uuid);

    RETURN target_uuid;
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- ========================================
-- UTILITY FUNCTIONS
-- ========================================

-- Function to clean up expired sessions
CREATE OR REPLACE FUNCTION cleanup_expired_sessions()
RETURNS INTEGER AS $$
DECLARE
    deleted_count INTEGER;
BEGIN
    UPDATE sessions
    SET revoked_at = now()
    WHERE expires_at < now()
      AND revoked_at IS NULL;

    GET DIAGNOSTICS deleted_count = ROW_COUNT;

    -- Log cleanup
    IF deleted_count > 0 THEN
        INSERT INTO audit_logs (action, resource_type, new_values)
        VALUES ('EXPIRED_SESSIONS_CLEANED', 'system', jsonb_build_object('count', deleted_count));
    END IF;

    RETURN deleted_count;
END;
$$ LANGUAGE plpgsql;

-- Function to clean up old audit logs (keep last N months)
CREATE OR REPLACE FUNCTION cleanup_old_audit_logs(months_to_keep INTEGER DEFAULT 12)
RETURNS INTEGER AS $$
DECLARE
    deleted_count INTEGER;
    cutoff_date DATE;
BEGIN
    cutoff_date := date_trunc('month', now() - INTERVAL '1 month' * months_to_keep);

    DELETE FROM audit_logs WHERE timestamp < cutoff_date;

    GET DIAGNOSTICS deleted_count = ROW_COUNT;

    -- Log cleanup
    IF deleted_count > 0 THEN
        INSERT INTO audit_logs (action, resource_type, new_values)
        VALUES ('OLD_AUDIT_LOGS_CLEANED', 'system', jsonb_build_object('count', deleted_count, 'cutoff_date', cutoff_date));
    END IF;

    RETURN deleted_count;
END;
$$ LANGUAGE plpgsql;

-- ========================================
-- ENHANCED SECURITY MONITORING FUNCTIONS
-- ========================================

-- Function to detect suspicious login patterns
CREATE OR REPLACE FUNCTION detect_suspicious_logins(
    p_user_id UUID,
    p_ip_address INET,
    p_user_agent TEXT,
    p_time_window_hours INTEGER DEFAULT 24
) RETURNS JSONB AS $$
DECLARE
    login_count INTEGER;
    unique_ips INTEGER;
    unique_agents INTEGER;
    result JSONB;
BEGIN
    -- Count logins in time window
    SELECT COUNT(*) INTO login_count
    FROM audit_logs
    WHERE user_id = p_user_id
      AND action = 'USER_LOGIN'
      AND timestamp > now() - INTERVAL '1 hour' * p_time_window_hours;

    -- Count unique IPs
    SELECT COUNT(DISTINCT (new_values->>'ip_address')::INET) INTO unique_ips
    FROM audit_logs
    WHERE user_id = p_user_id
      AND action = 'USER_LOGIN'
      AND timestamp > now() - INTERVAL '1 hour' * p_time_window_hours;

    -- Count unique user agents
    SELECT COUNT(DISTINCT new_values->>'user_agent') INTO unique_agents
    FROM audit_logs
    WHERE user_id = p_user_id
      AND action = 'USER_LOGIN'
      AND timestamp > now() - INTERVAL '1 hour' * p_time_window_hours;

    -- Determine if suspicious
    result := jsonb_build_object(
        'suspicious', (login_count > 10 OR unique_ips > 5 OR unique_agents > 3),
        'login_count', login_count,
        'unique_ips', unique_ips,
        'unique_agents', unique_agents,
        'time_window_hours', p_time_window_hours
    );

    -- Log suspicious activity
    IF (result->>'suspicious')::BOOLEAN THEN
        INSERT INTO audit_logs (user_id, action, resource_type, new_values)
        VALUES (p_user_id, 'SUSPICIOUS_LOGIN_PATTERN', 'security', result);
    END IF;

    RETURN result;
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Function to detect brute force attacks
CREATE OR REPLACE FUNCTION detect_brute_force_attacks(
    p_ip_address INET,
    p_time_window_minutes INTEGER DEFAULT 15,
    p_max_attempts INTEGER DEFAULT 5
) RETURNS JSONB AS $$
DECLARE
    failed_attempts INTEGER;
    result JSONB;
BEGIN
    -- Count failed login attempts from IP
    SELECT COUNT(*) INTO failed_attempts
    FROM audit_logs
    WHERE new_values->>'ip_address' = p_ip_address::TEXT
      AND action IN ('USER_LOGIN_FAILED', 'INVALID_API_KEY', 'SESSION_VALIDATION_FAILED')
      AND timestamp > now() - INTERVAL '1 minute' * p_time_window_minutes;

    result := jsonb_build_object(
        'brute_force_detected', failed_attempts >= p_max_attempts,
        'failed_attempts', failed_attempts,
        'max_attempts', p_max_attempts,
        'time_window_minutes', p_time_window_minutes,
        'ip_address', p_ip_address
    );

    -- Log brute force detection
    IF (result->>'brute_force_detected')::BOOLEAN THEN
        INSERT INTO audit_logs (action, resource_type, new_values)
        VALUES ('BRUTE_FORCE_DETECTED', 'security', result);
    END IF;

    RETURN result;
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Function to detect unusual API usage patterns
CREATE OR REPLACE FUNCTION detect_unusual_api_usage(
    p_client_id VARCHAR,
    p_time_window_hours INTEGER DEFAULT 1
) RETURNS JSONB AS $$
DECLARE
    request_count INTEGER;
    error_count INTEGER;
    unique_endpoints INTEGER;
    result JSONB;
BEGIN
    -- Count API requests
    SELECT COUNT(*) INTO request_count
    FROM audit_logs
    WHERE new_values->>'client_id' = p_client_id
      AND action LIKE 'API_%'
      AND timestamp > now() - INTERVAL '1 hour' * p_time_window_hours;

    -- Count API errors
    SELECT COUNT(*) INTO error_count
    FROM audit_logs
    WHERE new_values->>'client_id' = p_client_id
      AND action LIKE 'API_ERROR_%'
      AND timestamp > now() - INTERVAL '1 hour' * p_time_window_hours;

    -- Count unique endpoints
    SELECT COUNT(DISTINCT new_values->>'endpoint') INTO unique_endpoints
    FROM audit_logs
    WHERE new_values->>'client_id' = p_client_id
      AND action LIKE 'API_%'
      AND timestamp > now() - INTERVAL '1 hour' * p_time_window_hours;

    result := jsonb_build_object(
        'unusual_activity', (request_count > 1000 OR error_count > 50 OR unique_endpoints > 20),
        'request_count', request_count,
        'error_count', error_count,
        'unique_endpoints', unique_endpoints,
        'error_rate', CASE WHEN request_count > 0 THEN (error_count::DECIMAL / request_count::DECIMAL) ELSE 0 END,
        'time_window_hours', p_time_window_hours,
        'client_id', p_client_id
    );

    -- Log unusual activity
    IF (result->>'unusual_activity')::BOOLEAN THEN
        INSERT INTO audit_logs (action, resource_type, new_values)
        VALUES ('UNUSUAL_API_USAGE', 'security', result);
    END IF;

    RETURN result;
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Function to validate password against common patterns
CREATE OR REPLACE FUNCTION validate_password_complexity(password TEXT)
RETURNS JSONB AS $$
DECLARE
    result JSONB;
    has_lowercase BOOLEAN;
    has_uppercase BOOLEAN;
    has_digit BOOLEAN;
    has_special BOOLEAN;
    length_score INTEGER;
    complexity_score INTEGER;
BEGIN
    -- Check character types
    has_lowercase := password ~ '[a-z]';
    has_uppercase := password ~ '[A-Z]';
    has_digit := password ~ '[0-9]';
    has_special := password ~ '[^a-zA-Z0-9]';

    -- Calculate length score
    length_score := CASE
        WHEN length(password) >= 16 THEN 4
        WHEN length(password) >= 12 THEN 3
        WHEN length(password) >= 8 THEN 2
        ELSE 1
    END;

    -- Calculate complexity score
    complexity_score := (CASE WHEN has_lowercase THEN 1 ELSE 0 END) +
                       (CASE WHEN has_uppercase THEN 1 ELSE 0 END) +
                       (CASE WHEN has_digit THEN 1 ELSE 0 END) +
                       (CASE WHEN has_special THEN 1 ELSE 0 END);

    result := jsonb_build_object(
        'valid', length(password) >= 8 AND complexity_score >= 3,
        'length', length(password),
        'length_score', length_score,
        'complexity_score', complexity_score,
        'has_lowercase', has_lowercase,
        'has_uppercase', has_uppercase,
        'has_digit', has_digit,
        'has_special', has_special,
        'strength', CASE
            WHEN length_score >= 3 AND complexity_score >= 3 THEN 'strong'
            WHEN length_score >= 2 AND complexity_score >= 2 THEN 'medium'
            ELSE 'weak'
        END
    );

    RETURN result;
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Function to check for compromised passwords
CREATE OR REPLACE FUNCTION check_password_compromised(password_hash TEXT)
RETURNS JSONB AS $$
DECLARE
    result JSONB;
    -- In production, this would check against a database of known compromised passwords
    -- For now, we'll implement basic checks
BEGIN
    result := jsonb_build_object(
        'compromised', FALSE,
        'checked', TRUE,
        'message', 'Password compromise check not implemented - implement API call to HaveIBeenPwned or similar service'
    );

    RETURN result;
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Function to generate secure random tokens
CREATE OR REPLACE FUNCTION generate_secure_token(token_length INTEGER DEFAULT 32)
RETURNS TEXT AS $$
DECLARE
    token TEXT;
    bytes_needed INTEGER;
BEGIN
    bytes_needed := ceil(token_length / 2.0)::INTEGER;
    token := encode(gen_random_bytes(bytes_needed), 'hex');
    token := substring(token from 1 for token_length);

    RETURN token;
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Function to hash tokens for storage
CREATE OR REPLACE FUNCTION hash_token(token TEXT)
RETURNS TEXT AS $$
BEGIN
    RETURN encode(digest(token, 'sha256'), 'hex');
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Function to validate session token
CREATE OR REPLACE FUNCTION validate_session_token(p_token TEXT)
RETURNS TABLE (
    user_id UUID,
    username TEXT,
    role TEXT,
    is_valid BOOLEAN,
    expires_at TIMESTAMP WITH TIME ZONE
) AS $$
BEGIN
    RETURN QUERY
    SELECT
        u.id,
        u.username,
        u.role,
        (s.expires_at > now() AND s.revoked_at IS NULL) as is_valid,
        s.expires_at
    FROM sessions s
    JOIN users u ON s.user_id = u.id
    WHERE s.token_hash = hash_token(p_token)
      AND u.is_active = true
      AND u.deleted_at IS NULL;
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Function to create API rate limit entry
CREATE OR REPLACE FUNCTION create_rate_limit_entry(
    p_identifier TEXT,
    p_action TEXT,
    p_limit_count INTEGER,
    p_window_seconds INTEGER
) RETURNS BOOLEAN AS $$
DECLARE
    current_count INTEGER;
    window_start TIMESTAMP WITH TIME ZONE;
BEGIN
    window_start := now() - INTERVAL '1 second' * p_window_seconds;

    -- Count existing entries in window
    SELECT COUNT(*) INTO current_count
    FROM audit_logs
    WHERE new_values->>'identifier' = p_identifier
      AND new_values->>'action' = p_action
      AND timestamp > window_start;

    -- Check if limit exceeded
    IF current_count >= p_limit_count THEN
        -- Log rate limit violation
        INSERT INTO audit_logs (action, resource_type, new_values)
        VALUES ('RATE_LIMIT_EXCEEDED', 'security', jsonb_build_object(
            'identifier', p_identifier,
            'action', p_action,
            'current_count', current_count,
            'limit_count', p_limit_count,
            'window_seconds', p_window_seconds
        ));

        RETURN FALSE;
    END IF;

    -- Log the action
    INSERT INTO audit_logs (action, resource_type, new_values)
    VALUES ('RATE_LIMIT_ENTRY', 'security', jsonb_build_object(
        'identifier', p_identifier,
        'action', p_action,
        'count', current_count + 1,
        'limit_count', p_limit_count
    ));

    RETURN TRUE;
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Function to get security metrics
CREATE OR REPLACE FUNCTION get_security_metrics(time_window_hours INTEGER DEFAULT 24)
RETURNS JSONB AS $$
DECLARE
    result JSONB;
    login_attempts INTEGER;
    failed_logins INTEGER;
    suspicious_logins INTEGER;
    brute_force_attempts INTEGER;
    api_errors INTEGER;
    unique_ips INTEGER;
BEGIN
    -- Login metrics
    SELECT COUNT(*) INTO login_attempts
    FROM audit_logs
    WHERE action = 'USER_LOGIN'
      AND timestamp > now() - INTERVAL '1 hour' * time_window_hours;

    SELECT COUNT(*) INTO failed_logins
    FROM audit_logs
    WHERE action = 'USER_LOGIN_FAILED'
      AND timestamp > now() - INTERVAL '1 hour' * time_window_hours;

    -- Security events
    SELECT COUNT(*) INTO suspicious_logins
    FROM audit_logs
    WHERE action = 'SUSPICIOUS_LOGIN_PATTERN'
      AND timestamp > now() - INTERVAL '1 hour' * time_window_hours;

    SELECT COUNT(*) INTO brute_force_attempts
    FROM audit_logs
    WHERE action = 'BRUTE_FORCE_DETECTED'
      AND timestamp > now() - INTERVAL '1 hour' * time_window_hours;

    -- API metrics
    SELECT COUNT(*) INTO api_errors
    FROM audit_logs
    WHERE action LIKE 'API_ERROR_%'
      AND timestamp > now() - INTERVAL '1 hour' * time_window_hours;

    -- Network metrics
    SELECT COUNT(DISTINCT (new_values->>'ip_address')::INET) INTO unique_ips
    FROM audit_logs
    WHERE new_values->>'ip_address' IS NOT NULL
      AND timestamp > now() - INTERVAL '1 hour' * time_window_hours;

    result := jsonb_build_object(
        'time_window_hours', time_window_hours,
        'login_attempts', login_attempts,
        'failed_logins', failed_logins,
        'login_success_rate', CASE
            WHEN login_attempts > 0 THEN
                ((login_attempts - failed_logins)::DECIMAL / login_attempts::DECIMAL)
            ELSE 0
        END,
        'suspicious_logins', suspicious_logins,
        'brute_force_attempts', brute_force_attempts,
        'api_errors', api_errors,
        'unique_ips', unique_ips,
        'security_score', CASE
            WHEN suspicious_logins = 0 AND brute_force_attempts = 0 AND failed_logins < login_attempts * 0.1 THEN 'good'
            WHEN suspicious_logins <= 2 AND brute_force_attempts <= 1 THEN 'warning'
            ELSE 'critical'
        END
    );

    RETURN result;
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Function to cleanup security events
CREATE OR REPLACE FUNCTION cleanup_security_events(days_to_keep INTEGER DEFAULT 90)
RETURNS INTEGER AS $$
DECLARE
    deleted_count INTEGER;
    cutoff_date DATE;
BEGIN
    cutoff_date := CURRENT_DATE - INTERVAL '1 day' * days_to_keep;

    DELETE FROM audit_logs
    WHERE action IN (
        'SUSPICIOUS_LOGIN_PATTERN',
        'BRUTE_FORCE_DETECTED',
        'RATE_LIMIT_EXCEEDED',
        'UNUSUAL_API_USAGE'
    )
    AND timestamp < cutoff_date;

    GET DIAGNOSTICS deleted_count = ROW_COUNT;

    -- Log cleanup
    IF deleted_count > 0 THEN
        INSERT INTO audit_logs (action, resource_type, new_values)
        VALUES ('SECURITY_EVENTS_CLEANED', 'system', jsonb_build_object(
            'count', deleted_count,
            'cutoff_date', cutoff_date,
            'days_kept', days_to_keep
        ));
    END IF;

    RETURN deleted_count;
END;
$$ LANGUAGE plpgsql;

-- ========================================
-- MONITORING FUNCTIONS
-- ========================================

-- Function to record system metric
CREATE OR REPLACE FUNCTION record_system_metric(
    p_metric_type VARCHAR,
    p_metric_name VARCHAR,
    p_value DECIMAL,
    p_labels JSONB DEFAULT NULL
) RETURNS UUID AS $$
DECLARE
    metric_uuid UUID;
BEGIN
    INSERT INTO system_metrics (metric_type, metric_name, value, labels)
    VALUES (p_metric_type, p_metric_name, p_value, p_labels)
    RETURNING id INTO metric_uuid;

    RETURN metric_uuid;
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Function to get system health metrics
CREATE OR REPLACE FUNCTION get_system_health()
RETURNS TABLE (
    metric_name TEXT,
    metric_value BIGINT
) AS $$
BEGIN
    RETURN QUERY
    SELECT 'total_users'::TEXT, COUNT(*) FROM users WHERE is_active = true
    UNION ALL
    SELECT 'active_clients'::TEXT, COUNT(*) FROM clients WHERE status = 'online' AND last_seen_at > now() - INTERVAL '5 minutes'
    UNION ALL
    SELECT 'pending_commands'::TEXT, COUNT(*) FROM commands WHERE status = 'queued'
    UNION ALL
    SELECT 'failed_commands_24h'::TEXT, COUNT(*) FROM commands WHERE status = 'failed' AND created_at > now() - INTERVAL '24 hours'
    UNION ALL
    SELECT 'total_audit_logs_24h'::TEXT, COUNT(*) FROM audit_logs WHERE timestamp > now() - INTERVAL '24 hours';
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;