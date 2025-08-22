# BlackNet v2 - PHP Web Panel

A secure, modern PHP web panel for the BlackNet v2 educational cybersecurity platform. This web interface provides comprehensive management capabilities with advanced security features and educational content.

## Features

### Security Features
- **Multi-factor Authentication (MFA)** - TOTP-based two-factor authentication
- **CSRF Protection** - Cross-Site Request Forgery protection with secure tokens
- **Rate Limiting** - Brute force protection and request rate limiting
- **Secure Session Management** - Encrypted sessions with integrity validation
- **Input Validation & Sanitization** - Comprehensive input filtering
- **SQL Injection Prevention** - Prepared statements and parameterized queries
- **XSS Protection** - Output escaping and Content Security Policy
- **Security Headers** - Comprehensive HTTP security headers
- **Audit Logging** - Complete audit trail of all system activities

### Educational Features
- **Interactive Learning Modules** - Cybersecurity education content
- **Progress Tracking** - Monitor learning progress and achievements
- **Safe Environment** - Educational mode with restricted functionality
- **Knowledge Base** - Comprehensive cybersecurity documentation
- **Scenario-Based Learning** - Real-world cybersecurity scenarios

### User Interface
- **Modern Design** - Bootstrap 5 with custom styling
- **Responsive Layout** - Mobile-friendly interface
- **Real-time Updates** - Live system monitoring and notifications
- **Dark Mode Support** - Accessibility features
- **Multi-language Support** - Internationalization ready

## Requirements

- **PHP 8.1 or higher**
- **PostgreSQL 12+** or **MySQL 8.0+**
- **Composer** (PHP dependency manager)
- **Web Server** (Apache/Nginx) with URL rewriting
- **SSL Certificate** (recommended for production)

### PHP Extensions
- `ext-pdo` - Database access
- `ext-pdo_pgsql` or `ext-pdo_mysql` - PostgreSQL/MySQL support
- `ext-json` - JSON handling
- `ext-session` - Session management
- `ext-openssl` - Encryption functions
- `ext-hash` - Hashing functions
- `ext-filter` - Input filtering
- `ext-fileinfo` - File type detection

## Installation

### 1. Clone and Setup
```bash
git clone <repository-url>
cd blacknet-php-web-panel
```

### 2. Install Dependencies
```bash
composer install --no-dev --optimize-autoloader
```

### 3. Environment Configuration
```bash
cp .env.example .env
```

Edit `.env` file with your configuration:
```env
# Application
APP_NAME="BlackNet v2 Web Panel"
APP_ENV="production"
APP_KEY="base64:your-32-character-random-key-here"
APP_URL="https://your-domain.com"

# Database
DB_CONNECTION=pgsql
DB_HOST=localhost
DB_PORT=5432
DB_NAME=blacknet
DB_USER=blacknet_user
DB_PASS=your_secure_password

# Security
BCRYPT_ROUNDS=12
CSRF_TOKEN_LENGTH=32
MAX_LOGIN_ATTEMPTS=5
LOCKOUT_TIME=900
RATE_LIMIT_REQUESTS=60
```

### 4. Generate Application Key
```bash
php -r "echo 'APP_KEY=base64:' . base64_encode(random_bytes(32)) . PHP_EOL;"
```

### 5. Database Setup
```bash
# Run database migrations (if using Phinx)
php vendor/bin/phinx migrate

# Or import the schema directly
psql -U blacknet_user -d blacknet < database/schema.sql
```

### 6. Web Server Configuration

#### Apache (.htaccess)
```apache
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteBase /
    RewriteRule ^index\.php$ - [L]
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteRule . /index.php [L]
</IfModule>
```

#### Nginx
```nginx
server {
    listen 80;
    server_name your-domain.com;
    root /path/to/blacknet-php-web-panel/public;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/var/run/php/php8.1-fpm.sock;
        fastcgi_index index.php;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        include fastcgi_params;
    }

    # Security headers
    add_header X-Frame-Options DENY;
    add_header X-Content-Type-Options nosniff;
    add_header X-XSS-Protection "1; mode=block";
    add_header Strict-Transport-Security "max-age=31536000; includeSubDomains; preload";
}
```

### 7. File Permissions
```bash
chmod 755 public/
chmod 755 storage/
chmod 755 logs/
chmod 644 .env
```

## Usage

### Basic Usage
1. **Access the application** at your configured URL
2. **Create an admin account** through the registration system
3. **Login** with your credentials
4. **Access the dashboard** to manage the system

### User Roles
- **Admin** - Full system access, user management, system configuration
- **Analyst** - Can execute commands, view audit logs, analyze data
- **User** - Basic access, view assigned data, educational content

### Educational Features
- Browse educational modules in the dashboard
- Track learning progress
- Access cybersecurity documentation
- Participate in safe, educational scenarios

## Security Considerations

### Production Deployment
1. **Enable HTTPS** - Always use SSL/TLS in production
2. **Secure Database** - Use strong passwords and limit database user privileges
3. **Regular Updates** - Keep PHP, web server, and dependencies updated
4. **Security Monitoring** - Monitor logs for suspicious activity
5. **Backup Strategy** - Regular database and file backups

### Configuration Security
- Never commit `.env` files to version control
- Use strong, unique passwords for all services
- Rotate encryption keys regularly
- Enable two-factor authentication for admin accounts

### Educational Mode
The system includes an educational mode that:
- Restricts dangerous operations
- Provides learning feedback
- Monitors and logs all activities
- Prevents real-world impact

## API Documentation

### Authentication Endpoints
- `POST /api/auth/login` - User login
- `POST /api/auth/logout` - User logout
- `POST /api/auth/mfa` - MFA verification

### System Endpoints
- `GET /api/system/stats` - System statistics
- `GET /api/system/health` - System health check
- `GET /api/audit/logs` - Audit log access

### Educational Endpoints
- `GET /api/education/modules` - List educational modules
- `POST /api/education/progress` - Update learning progress

## Development

### Development Setup
```bash
composer install
cp .env.example .env
# Edit .env for development settings
php -S localhost:8000 -t public
```

### Testing
```bash
# Run PHPUnit tests
composer test

# Run with coverage
composer test-coverage

# Run static analysis
composer analyze

# Run linting
composer lint
```

### Code Style
```bash
# Fix code style
composer fix

# Check code style
composer style-check
```

## Troubleshooting

### Common Issues

1. **Blank Page**
   - Check PHP error logs
   - Verify file permissions
   - Check `.env` configuration

2. **Database Connection Failed**
   - Verify database credentials in `.env`
   - Check database server status
   - Ensure PHP database extensions are installed

3. **CSRF Token Errors**
   - Clear browser cache and cookies
   - Check session configuration
   - Verify CSRF token generation

4. **Permission Denied**
   - Check file and directory permissions
   - Verify user roles and permissions
   - Check audit logs for access attempts

### Debug Mode
Enable debug mode in `.env`:
```env
APP_ENV=development
APP_DEBUG=true
```

### Logging
Logs are stored in the `logs/` directory:
- `app.log` - Application logs
- `security.log` - Security events
- `audit.log` - Audit trail
- `error.log` - PHP errors

## Contributing

1. Fork the repository
2. Create a feature branch
3. Make your changes
4. Add tests for new functionality
5. Submit a pull request

### Code Standards
- Follow PSR-12 coding standards
- Use meaningful variable and function names
- Add PHPDoc comments for all classes and methods
- Write unit tests for new features

## License

This project is licensed under the MIT License. See the LICENSE file for details.

## Disclaimer

This software is designed for educational and research purposes only. Any use outside of educational environments is strictly prohibited. The authors are not responsible for any misuse of this software.

## Support

- Documentation: Check the `docs/` directory
- Issues: Create an issue in the repository
- Security: Report security issues privately to the maintainers

---

**BlackNet v2** - Advancing Cybersecurity Education Through Safe, Practical Learning