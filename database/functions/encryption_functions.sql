-- BlackNET v2 Encryption Functions
-- Functions for data encryption at rest using AES-256-GCM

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

-- Function to generate encryption keys for different purposes
CREATE OR REPLACE FUNCTION generate_encryption_key(key_purpose TEXT)
RETURNS TEXT AS $$
DECLARE
    key_bytes BYTEA;
    key_hex TEXT;
BEGIN
    -- Generate 256-bit key
    key_bytes := gen_random_bytes(32);
    key_hex := encode(key_bytes, 'hex');

    -- Log key generation
    INSERT INTO audit_logs (action, resource_type, new_values)
    VALUES ('ENCRYPTION_KEY_GENERATED', 'system', jsonb_build_object('purpose', key_purpose));

    RETURN key_hex;
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Function to rotate encryption keys
CREATE OR REPLACE FUNCTION rotate_encryption_key(key_purpose TEXT)
RETURNS TEXT AS $$
DECLARE
    new_key TEXT;
    old_key_setting TEXT;
BEGIN
    -- Generate new key
    new_key := generate_encryption_key(key_purpose);

    -- Get old key setting name
    old_key_setting := 'app.' || key_purpose || '_encryption_key';

    -- Update the setting (in production, this would update a secure key store)
    -- For now, we'll just return the new key
    -- PERFORM set_config(old_key_setting, new_key, false);

    -- Log key rotation
    INSERT INTO audit_logs (action, resource_type, new_values)
    VALUES ('ENCRYPTION_KEY_ROTATED', 'system', jsonb_build_object('purpose', key_purpose));

    RETURN new_key;
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Function to validate encryption keys
CREATE OR REPLACE FUNCTION validate_encryption_keys()
RETURNS TABLE (
    key_purpose TEXT,
    key_length INTEGER,
    is_valid BOOLEAN,
    last_rotation TIMESTAMP WITH TIME ZONE
) AS $$
BEGIN
    RETURN QUERY
    SELECT
        'encryption'::TEXT,
        length(current_setting('app.encryption_key', true)) as key_length,
        (length(current_setting('app.encryption_key', true)) = 64) as is_valid,
        now() as last_rotation
    UNION ALL
    SELECT
        'email'::TEXT,
        length(current_setting('app.email_encryption_key', true)) as key_length,
        (length(current_setting('app.email_encryption_key', true)) = 64) as is_valid,
        now() as last_rotation
    UNION ALL
    SELECT
        'ip'::TEXT,
        length(current_setting('app.ip_encryption_key', true)) as key_length,
        (length(current_setting('app.ip_encryption_key', true)) = 64) as is_valid,
        now() as last_rotation
    UNION ALL
    SELECT
        'user_agent'::TEXT,
        length(current_setting('app.ua_encryption_key', true)) as key_length,
        (length(current_setting('app.ua_encryption_key', true)) = 64) as is_valid,
        now() as last_rotation
    UNION ALL
    SELECT
        'command'::TEXT,
        length(current_setting('app.command_encryption_key', true)) as key_length,
        (length(current_setting('app.command_encryption_key', true)) = 64) as is_valid,
        now() as last_rotation
    UNION ALL
    SELECT
        'malware'::TEXT,
        length(current_setting('app.malware_encryption_key', true)) as key_length,
        (length(current_setting('app.malware_encryption_key', true)) = 64) as is_valid,
        now() as last_rotation;
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Function to encrypt entire table column
CREATE OR REPLACE FUNCTION encrypt_table_column(
    table_name TEXT,
    column_name TEXT,
    key_purpose TEXT DEFAULT 'encryption'
) RETURNS INTEGER AS $$
DECLARE
    update_query TEXT;
    row_count INTEGER;
BEGIN
    -- Build dynamic update query
    update_query := format(
        'UPDATE %I SET %I = encrypt_sensitive_data(%I::TEXT, current_setting(''app.%s_encryption_key'', true)) WHERE %I IS NOT NULL',
        table_name, column_name, column_name, key_purpose, column_name
    );

    -- Execute the update
    EXECUTE update_query;

    GET DIAGNOSTICS row_count = ROW_COUNT;

    -- Log the encryption operation
    INSERT INTO audit_logs (action, resource_type, new_values)
    VALUES ('TABLE_COLUMN_ENCRYPTED', 'database',
        jsonb_build_object('table', table_name, 'column', column_name, 'rows_affected', row_count));

    RETURN row_count;
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Function to decrypt entire table column
CREATE OR REPLACE FUNCTION decrypt_table_column(
    table_name TEXT,
    column_name TEXT,
    key_purpose TEXT DEFAULT 'encryption'
) RETURNS INTEGER AS $$
DECLARE
    update_query TEXT;
    row_count INTEGER;
BEGIN
    -- Build dynamic update query
    update_query := format(
        'UPDATE %I SET %I = decrypt_sensitive_data(%I, current_setting(''app.%s_encryption_key'', true)) WHERE %I IS NOT NULL',
        table_name, column_name, column_name, key_purpose, column_name
    );

    -- Execute the update
    EXECUTE update_query;

    GET DIAGNOSTICS row_count = ROW_COUNT;

    -- Log the decryption operation
    INSERT INTO audit_logs (action, resource_type, new_values)
    VALUES ('TABLE_COLUMN_DECRYPTED', 'database',
        jsonb_build_object('table', table_name, 'column', column_name, 'rows_affected', row_count));

    RETURN row_count;
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;