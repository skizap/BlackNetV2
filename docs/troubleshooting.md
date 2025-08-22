# BlackNET v2 Troubleshooting Guide

## 🔍 Quick Problem Diagnosis

This guide helps you diagnose and resolve common issues with BlackNET v2. Follow the systematic approach below to identify and fix problems efficiently.

## 📋 Pre-Troubleshooting Checklist

Before starting troubleshooting, verify these basic requirements:

### System Requirements Check
```bash
# Check available memory
free -h

# Check available disk space
df -h

# Check CPU cores
nproc

# Check system load
uptime
```

### Service Status Check
```bash
# Check if services are running
sudo systemctl status blacknet-api
sudo systemctl status blacknet-database
sudo systemctl status blacknet-redis

# Or for Docker setup
docker-compose ps
```

### Log File Locations
```bash
# Application logs
tail -f /var/log/blacknet/api.log
tail -f /var/log/blacknet/client.log
tail -f /var/log/blacknet/security.log

# System logs
sudo tail -f /var/log/syslog
sudo tail -f /var/log/auth.log

# Docker logs
docker-compose logs -f api
docker-compose logs -f database
```

## 🚨 Common Issues and Solutions

### Issue 1: Installation Problems

#### Docker Installation Issues

**Problem:** Docker commands fail with permission errors
```bash
# Error: Got permission denied while trying to connect to the Docker daemon socket
```

**Solutions:**
```bash
# 1. Add user to docker group
sudo usermod -aG docker $USER

# 2. Restart Docker service
sudo systemctl restart docker

# 3. Logout and login again to apply group changes
# Or use newgrp docker

# 4. Test Docker access
docker run hello-world
```

**Problem:** Docker images fail to pull
```bash
# Error: manifest unknown
```

**Solutions:**
```bash
# 1. Check internet connection
ping google.com

# 2. Login to Docker registry (if using private registry)
docker login

# 3. Clear Docker cache
docker system prune -a

# 4. Pull specific image
docker pull blacknet/api:latest
```

#### Node.js Installation Issues

**Problem:** npm install fails with permission errors
```bash
# Error: EACCES: permission denied
```

**Solutions:**
```bash
# 1. Use npm with sudo (not recommended)
sudo npm install

# 2. Fix npm permissions (recommended)
mkdir ~/.npm-global
npm config set prefix '~/.npm-global'
echo 'export PATH=~/.npm-global/bin:$PATH' >> ~/.bashrc
source ~/.bashrc

# 3. Use npx instead of global installs
npx create-react-app my-app
```

### Issue 2: Database Connection Problems

#### PostgreSQL Connection Issues

**Problem:** Cannot connect to PostgreSQL database
```bash
# Error: connection to server at "localhost" (127.0.0.1), port 5432 failed
```

**Solutions:**
```bash
# 1. Check if PostgreSQL is running
sudo systemctl status postgresql

# 2. Start PostgreSQL service
sudo systemctl start postgresql

# 3. Check PostgreSQL logs
sudo tail -f /var/log/postgresql/postgresql-15-main.log

# 4. Verify connection settings
psql -h localhost -U blacknet_user -d blacknet

# 5. Check pg_hba.conf for connection permissions
sudo nano /etc/postgresql/15/main/pg_hba.conf

# 6. Restart PostgreSQL after configuration changes
sudo systemctl restart postgresql
```

**Problem:** Database authentication fails
```bash
# Error: FATAL: password authentication failed for user "blacknet_user"
```

**Solutions:**
```bash
# 1. Reset user password
sudo -u postgres psql
ALTER USER blacknet_user PASSWORD 'new_password';
\q

# 2. Update .env file with new password
nano .env

# 3. Verify password in database
PGPASSWORD=new_password psql -h localhost -U blacknet_user -d blacknet -c "SELECT 1;"
```

#### Database Migration Issues

**Problem:** Migrations fail to run
```bash
# Error: relation "users" does not exist
```

**Solutions:**
```bash
# 1. Check migration status
npm run migrate:status

# 2. Reset migrations (CAUTION: destroys data)
npm run migrate:reset

# 3. Run migrations manually
npm run migrate

# 4. Check migration files
ls database/migrations/

# 5. Verify database connection
npm run db:connect
```

### Issue 3: API Server Problems

#### Server Won't Start

**Problem:** API server fails to start
```bash
# Error: listen EADDRINUSE: address already in use :::3000
```

**Solutions:**
```bash
# 1. Check what's using the port
lsof -i :3000
netstat -tlnp | grep :3000

# 2. Kill the process using the port
kill -9 <PID>

# 3. Change port in .env file
echo "API_PORT=3001" >> .env

# 4. Check for zombie processes
ps aux | grep node
```

**Problem:** Environment variables not loaded
```bash
# Error: process.env.DB_HOST is undefined
```

**Solutions:**
```bash
# 1. Check .env file exists
ls -la .env

# 2. Verify .env file contents
cat .env

# 3. Install dotenv package
npm install dotenv

# 4. Load .env in your application
require('dotenv').config()

# 5. Check file permissions
chmod 600 .env
```

#### API Authentication Issues

**Problem:** JWT token validation fails
```bash
# Error: JsonWebTokenError: invalid signature
```

**Solutions:**
```bash
# 1. Verify JWT secret in .env
echo $JWT_SECRET

# 2. Generate new JWT secret
openssl rand -hex 32

# 3. Update .env file
nano .env

# 4. Restart API server
npm restart

# 5. Clear client-side token cache
# Users need to re-login
```

### Issue 4: Client Connection Issues

#### Bot Client Connection Problems

**Problem:** Clients cannot connect to server
```bash
# Error: Connection refused
```

**Solutions:**
```bash
# 1. Check server is running
curl http://localhost:3000/api/health

# 2. Verify firewall settings
sudo ufw status
sudo iptables -L

# 3. Check network connectivity
telnet localhost 3000

# 4. Verify client configuration
cat python-bot/config/bot_config.json

# 5. Check client logs
tail -f python-bot/logs/client.log
```

**Problem:** Client authentication fails
```bash
# Error: Authentication failed
```

**Solutions:**
```bash
# 1. Verify API key in client config
cat python-bot/config/bot_config.json

# 2. Generate new API key from dashboard
# Go to Settings > API Keys > Generate New Key

# 3. Update client configuration
nano python-bot/config/bot_config.json

# 4. Restart client
python python-bot/src/bot_client.py restart
```

### Issue 5: Web Interface Problems

#### Dashboard Not Loading

**Problem:** Web dashboard shows blank page
```bash
# Console Error: Failed to load resource
```

**Solutions:**
```bash
# 1. Check frontend build
npm run build

# 2. Verify static file serving
ls -la dist/

# 3. Check web server configuration
cat /etc/nginx/sites-available/blacknet

# 4. Restart web server
sudo systemctl restart nginx

# 5. Clear browser cache
# Ctrl+Shift+R or Cmd+Shift+R
```

**Problem:** Login page not accessible
```bash
# Error: 404 Not Found
```

**Solutions:**
```bash
# 1. Check routing configuration
cat src/routes/auth.js

# 2. Verify middleware setup
cat src/middleware/auth.js

# 3. Check database for user accounts
PGPASSWORD=your_password psql -h localhost -U blacknet_user -d blacknet -c "SELECT username FROM users;"

# 4. Reset admin password
npm run admin:reset-password
```

### Issue 6: Performance Issues

#### High CPU Usage

**Problem:** System CPU usage is consistently high
```bash
# Check CPU usage
top
htop
```

**Solutions:**
```bash
# 1. Identify high CPU processes
ps aux --sort=-%cpu | head -10

# 2. Check database performance
PGPASSWORD=your_password psql -h localhost -U blacknet_user -d blacknet -c "SELECT * FROM pg_stat_activity;"

# 3. Optimize database queries
# Add indexes to frequently queried columns
PGPASSWORD=your_password psql -h localhost -U blacknet_user -d blacknet -c "CREATE INDEX CONCURRENTLY idx_commands_status ON commands(status);"

# 4. Implement caching
# Configure Redis for session storage
cat config/redis.json

# 5. Scale horizontally
# Add more application instances
docker-compose up --scale api=3
```

#### High Memory Usage

**Problem:** System running out of memory
```bash
# Check memory usage
free -h
vmstat -s
```

**Solutions:**
```bash
# 1. Identify memory-intensive processes
ps aux --sort=-%mem | head -10

# 2. Configure Node.js memory limits
node --max-old-space-size=4096 server.js

# 3. Optimize database connections
# Set connection pool limits
cat config/database.json

# 4. Implement memory monitoring
# Add memory usage alerts
cat monitoring/alerts.yml

# 5. Restart services to free memory
sudo systemctl restart blacknet-api
```

#### Slow Response Times

**Problem:** API responses are slow
```bash
# Test response time
curl -o /dev/null -s -w "%{time_total}\n" http://localhost:3000/api/health
```

**Solutions:**
```bash
# 1. Check database query performance
PGPASSWORD=your_password psql -h localhost -U blacknet_user -d blacknet -c "EXPLAIN ANALYZE SELECT * FROM commands LIMIT 100;"

# 2. Add database indexes
PGPASSWORD=your_password psql -h localhost -U blacknet_user -d blacknet -c "CREATE INDEX CONCURRENTLY idx_commands_created_at ON commands(created_at);"

# 3. Implement query caching
# Configure Redis for query results
cat config/cache.json

# 4. Optimize application code
# Use async/await properly
# Implement connection pooling

# 5. Add load balancing
# Configure nginx load balancer
cat /etc/nginx/sites-available/blacknet
```

### Issue 7: Security Issues

#### SSL/TLS Configuration Problems

**Problem:** SSL certificate errors
```bash
# Error: SSL certificate has expired
```

**Solutions:**
```bash
# 1. Check certificate expiration
openssl x509 -in /etc/letsencrypt/live/your-domain.com/cert.pem -text -noout | grep "Not After"

# 2. Renew Let's Encrypt certificate
sudo certbot renew

# 3. Restart web server
sudo systemctl restart nginx

# 4. Check certificate chain
openssl verify -CAfile /etc/letsencrypt/live/your-domain.com/chain.pem /etc/letsencrypt/live/your-domain.com/cert.pem
```

**Problem:** Mixed content warnings
```bash
# Error: Mixed Content: The page was loaded over HTTPS, but requested an insecure resource
```

**Solutions:**
```bash
# 1. Update all URLs to HTTPS
grep -r "http://" src/
# Replace with https://

# 2. Configure Content Security Policy
# Add CSP headers in nginx
add_header Content-Security-Policy "default-src 'self' https:; script-src 'self' 'unsafe-inline' https:; style-src 'self' 'unsafe-inline' https:;" always;

# 3. Force HTTPS redirect
# Update nginx configuration
return 301 https://$server_name$request_uri;
```

#### Authentication Security Issues

**Problem:** Account lockout due to failed login attempts
```bash
# Error: Account temporarily locked due to multiple failed login attempts
```

**Solutions:**
```bash
# 1. Reset account lockout (admin only)
PGPASSWORD=your_password psql -h localhost -U blacknet_user -d blacknet -c "UPDATE users SET locked_until = NULL, failed_attempts = 0 WHERE username = 'username';"

# 2. Configure lockout settings
cat config/security.json

# 3. Implement CAPTCHA after failed attempts
# Configure in application settings

# 4. Check for brute force attacks
# Review security logs
tail -f /var/log/blacknet/security.log
```

## 🔧 Advanced Troubleshooting

### Log Analysis

#### Application Log Analysis
```bash
# Search for specific errors
grep "ERROR" /var/log/blacknet/api.log | tail -20

# Find authentication failures
grep "Authentication failed" /var/log/blacknet/security.log

# Check for database connection issues
grep "connection" /var/log/blacknet/api.log

# Monitor real-time logs
tail -f /var/log/blacknet/api.log | grep -E "(ERROR|WARN)"
```

#### System Log Analysis
```bash
# Check system resource usage
dmesg | grep -i "out of memory"

# Monitor disk I/O
iostat -x 1

# Check network connectivity
netstat -tuln | grep LISTEN

# Monitor system load
vmstat 1
```

### Database Debugging

#### Query Performance Analysis
```sql
-- Find slow queries
SELECT query, calls, total_time, mean_time, rows
FROM pg_stat_statements
ORDER BY mean_time DESC
LIMIT 10;

-- Check table sizes
SELECT schemaname, tablename, attname, n_distinct, correlation
FROM pg_stats
WHERE tablename = 'commands';

-- Find unused indexes
SELECT indexname, tablename
FROM pg_indexes
WHERE indexname NOT IN (
    SELECT indexname
    FROM pg_stat_user_indexes
    WHERE idx_scan > 0
);
```

#### Database Health Check
```bash
# Check database size
PGPASSWORD=your_password psql -h localhost -U blacknet_user -d blacknet -c "SELECT pg_size_pretty(pg_database_size('blacknet'));"

# Check table sizes
PGPASSWORD=your_password psql -h localhost -U blacknet_user -d blacknet -c "SELECT schemaname, tablename, pg_size_pretty(pg_total_relation_size(schemaname||'.'||tablename)) as size FROM pg_tables ORDER BY pg_total_relation_size(schemaname||'.'||tablename) DESC LIMIT 10;"

# Check connection count
PGPASSWORD=your_password psql -h localhost -U blacknet_user -d blacknet -c "SELECT count(*) FROM pg_stat_activity;"

# Check for locks
PGPASSWORD=your_password psql -h localhost -U blacknet_user -d blacknet -c "SELECT * FROM pg_locks WHERE NOT granted;"
```

### Network Debugging

#### Network Connectivity Tests
```bash
# Test basic connectivity
ping -c 4 google.com

# Test DNS resolution
nslookup your-domain.com

# Test port connectivity
telnet localhost 3000
nc -zv localhost 3000

# Check firewall rules
sudo ufw status
sudo iptables -L -n

# Monitor network traffic
sudo tcpdump -i any port 3000 -n
```

#### SSL/TLS Debugging
```bash
# Test SSL certificate
openssl s_client -connect your-domain.com:443 -servername your-domain.com

# Check certificate details
openssl x509 -in /path/to/cert.pem -text -noout

# Test SSL configuration
sslscan your-domain.com

# Check for SSL vulnerabilities
nmap --script ssl-enum-ciphers -p 443 your-domain.com
```

## 📊 Monitoring and Alerting

### Setting Up Monitoring

#### System Monitoring
```bash
# Install monitoring tools
sudo apt install htop iotop nmon

# Monitor system resources
htop

# Monitor disk I/O
iotop

# Monitor network
nmon
```

#### Application Monitoring
```bash
# Check application health
curl http://localhost:3000/api/health

# Monitor API endpoints
curl http://localhost:3000/api/monitoring/metrics

# Check service status
docker-compose ps

# Monitor logs
docker-compose logs -f --tail=100
```

### Alert Configuration

#### Email Alerts
```bash
# Configure email alerts
cat config/alerts.json

# Test email configuration
npm run test:email

# Check email logs
tail -f /var/log/mail.log
```

#### System Alerts
```bash
# Configure system monitoring alerts
cat monitoring/prometheus/alerts.yml

# Set up disk space alerts
df -h | awk 'NR>1 {if ($5+0 > 90) print "Warning: " $1 " is " $5 " full"}'

# Set up memory alerts
free | awk 'NR==2 {if ($3/$2 * 100 > 90) print "Warning: Memory usage is " $3/$2 * 100 "%"}'
```

## 🔄 Recovery Procedures

### Data Recovery

#### Database Backup Recovery
```bash
# List available backups
ls -la /opt/backups/blacknet/

# Restore from backup
PGPASSWORD=your_password pg_restore -h localhost -U blacknet_user -d blacknet /opt/backups/blacknet/blacknet_backup.sql

# Verify restoration
PGPASSWORD=your_password psql -h localhost -U blacknet_user -d blacknet -c "SELECT count(*) FROM users;"
```

#### Configuration Recovery
```bash
# Restore configuration backup
cp /opt/backups/blacknet/.env_backup /opt/blacknet-v2/.env

# Restore application config
cp -r /opt/backups/blacknet/config_backup/* /opt/blacknet-v2/config/

# Restart services
sudo systemctl restart blacknet-api
```

### Service Recovery

#### Emergency Service Restart
```bash
# Stop all services
docker-compose down

# Clean up resources
docker system prune -f

# Restart services
docker-compose up -d

# Check service health
docker-compose ps
```

#### Database Recovery
```bash
# Stop database service
sudo systemctl stop postgresql

# Start in recovery mode
sudo -u postgres pg_ctl -D /var/lib/postgresql/15/main start

# Check recovery status
PGPASSWORD=your_password psql -h localhost -U blacknet_user -d blacknet -c "SELECT pg_is_in_recovery();"
```

## 📞 Getting Help

### Support Resources

#### Community Support
- **GitHub Issues**: [github.com/your-org/blacknet-v2/issues](https://github.com/your-org/blacknet-v2/issues)
- **Discussion Forum**: [community.blacknet-v2.org](https://community.blacknet-v2.org)
- **Discord Server**: [discord.gg/blacknet-v2](https://discord.gg/blacknet-v2)

#### Professional Support
- **Email Support**: support@blacknet-v2.org
- **Emergency Support**: emergency@blacknet-v2.org (24/7)
- **Documentation**: [docs.blacknet-v2.org](https://docs.blacknet-v2.org)

### Debug Information Collection

#### System Information Script
```bash
#!/bin/bash
# debug-info.sh - Collect system information for troubleshooting

echo "=== BlackNET v2 Debug Information ==="
echo "Timestamp: $(date)"
echo "System: $(uname -a)"
echo ""

echo "=== Docker Information ==="
docker --version
docker-compose --version
docker ps
echo ""

echo "=== Node.js Information ==="
node --version
npm --version
echo ""

echo "=== Database Information ==="
PGPASSWORD=your_password psql -h localhost -U blacknet_user -d blacknet -c "SELECT version();" 2>/dev/null || echo "Database connection failed"
echo ""

echo "=== Service Status ==="
systemctl status blacknet-api --no-pager -l || echo "Service status check failed"
echo ""

echo "=== Recent Logs ==="
tail -20 /var/log/blacknet/api.log 2>/dev/null || echo "Log file not found"
echo ""

echo "=== Resource Usage ==="
free -h
df -h
uptime
echo ""
```

**Usage:**
```bash
chmod +x debug-info.sh
./debug-info.sh > debug-info.txt
# Attach debug-info.txt to your support request
```

## 🚨 Emergency Procedures

### Critical System Failure

#### Immediate Actions
1. **Stop all services** to prevent data corruption
   ```bash
   docker-compose down
   ```

2. **Preserve logs** for analysis
   ```bash
   cp -r /var/log/blacknet /opt/backups/logs_$(date +%Y%m%d_%H%M%S)
   ```

3. **Create system backup** if possible
   ```bash
   tar -czf /opt/backups/emergency_backup_$(date +%Y%m%d_%H%M%S).tar.gz /opt/blacknet-v2
   ```

4. **Contact emergency support**
   - Email: emergency@blacknet-v2.org
   - Phone: +1-555-EMERGENCY

#### Recovery Steps
1. **Assess damage** and identify root cause
2. **Restore from backup** if data loss occurred
3. **Rebuild services** with latest stable version
4. **Test thoroughly** before going live
5. **Document incident** for future prevention

### Security Incident Response

#### Breach Detection
1. **Monitor security logs** for suspicious activity
   ```bash
   tail -f /var/log/blacknet/security.log | grep -E "(breach|attack|unauthorized)"
   ```

2. **Check system integrity**
   ```bash
   # Verify file integrity
   find /opt/blacknet-v2 -type f -exec sha256sum {} \; > integrity_check.txt
   ```

3. **Isolate affected systems**
   ```bash
   # Block suspicious IPs
   sudo ufw deny from suspicious_ip
   ```

#### Incident Reporting
1. **Document all findings**
2. **Preserve evidence** (logs, files, network captures)
3. **Report to authorities** if required by law
4. **Notify affected users** if necessary
5. **Implement fixes** and security improvements

---

**Remember:** Systematic troubleshooting is key to resolving issues efficiently. Always start with the basics and work your way through the problem systematically. When in doubt, don't hesitate to ask for help from the community or professional support.

**Need more help?** Check the [Installation Guide](installation.md), [API Documentation](api.md), or visit our [Community Forum](https://community.blacknet-v2.org).