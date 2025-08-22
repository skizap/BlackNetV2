# Contributing to BlackNET v2

## 🤝 Welcome Contributors!

Thank you for your interest in contributing to BlackNET v2! This document provides guidelines and instructions for contributing to this educational cybersecurity platform.

## 📋 Table of Contents

- [Code of Conduct](#code-of-conduct)
- [Getting Started](#getting-started)
- [Development Setup](#development-setup)
- [Contributing Guidelines](#contributing-guidelines)
- [Pull Request Process](#pull-request-process)
- [Development Workflow](#development-workflow)
- [Testing](#testing)
- [Documentation](#documentation)
- [Security Considerations](#security-considerations)
- [Educational Contributions](#educational-contributions)
- [Community](#community)

## 📜 Code of Conduct

### Our Pledge

We as members, contributors, and leaders pledge to make participation in our community a harassment-free experience for everyone, regardless of age, body size, visible or invisible disability, ethnicity, sex characteristics, gender identity and expression, level of experience, education, socio-economic status, nationality, personal appearance, race, religion, or sexual identity and orientation.

### Our Standards

**Examples of behavior that contributes to a positive environment:**

- Using welcoming and inclusive language
- Being respectful of differing viewpoints and experiences
- Gracefully accepting constructive criticism
- Focusing on what is best for the community
- Showing empathy towards other community members

**Examples of unacceptable behavior:**

- The use of sexualized language or imagery
- Trolling, insulting/derogatory comments, and personal attacks
- Public or private harassment
- Publishing others' private information without permission
- Other conduct which could reasonably be considered inappropriate

### Scope

This Code of Conduct applies within all community spaces, and also applies when an individual is officially representing the community in public spaces.

## 🚀 Getting Started

### Prerequisites

Before contributing, ensure you have:

- **Git** (2.34+)
- **Node.js** (18.17+ LTS)
- **Python** (3.11+)
- **Docker** (20.10+)
- **PostgreSQL** (15+)
- **Redis** (7.0+)
- **GitHub account**

### Fork and Clone

1. **Fork the repository** on GitHub
2. **Clone your fork** locally:
   ```bash
   git clone https://github.com/your-username/blacknet-v2.git
   cd blacknet-v2
   ```

3. **Add upstream remote**:
   ```bash
   git remote add upstream https://github.com/original-org/blacknet-v2.git
   ```

4. **Create a feature branch**:
   ```bash
   git checkout -b feature/your-feature-name
   ```

## 🛠️ Development Setup

### Environment Configuration

1. **Copy environment template**:
   ```bash
   cp .env.example .env
   ```

2. **Configure development settings**:
   ```env
   # Development settings
   NODE_ENV=development
   DEBUG=true
   LOG_LEVEL=debug

   # Database
   DB_HOST=localhost
   DB_NAME=blacknet_dev
   DB_USER=blacknet_dev
   DB_PASSWORD=dev_password

   # Security (use secure values for production)
   JWT_SECRET=dev_jwt_secret_key
   ENCRYPTION_KEY=dev_32_char_encryption_key
   ```

### Install Dependencies

**Backend/API:**
```bash
npm install
```

**Python Bot:**
```bash
cd python-bot
pip install -r requirements.txt
```

**Database:**
```bash
# Install database dependencies
npm run db:setup
```

### Start Development Environment

**Using Docker (Recommended):**
```bash
# Start all services
make setup-dev
make dev

# Or manually
docker-compose -f docker-compose.dev.yml up -d
```

**Manual Setup:**
```bash
# Start database
sudo systemctl start postgresql
sudo systemctl start redis

# Start backend
npm run dev

# Start frontend (if applicable)
cd frontend
npm run dev
```

### Verify Setup

```bash
# Check API health
curl http://localhost:3000/api/health

# Check database connection
npm run db:connect

# Run tests
npm test
```

## 📝 Contributing Guidelines

### Types of Contributions

#### 🐛 Bug Reports
- Use the GitHub issue tracker
- Include detailed reproduction steps
- Provide system information
- Include relevant logs

#### ✨ Feature Requests
- Clearly describe the feature
- Explain the use case
- Provide examples if possible
- Consider educational value

#### 📖 Documentation
- Fix typos and improve clarity
- Add missing documentation
- Update existing docs for accuracy
- Translate documentation

#### 🧪 Tests
- Write unit tests for new features
- Improve existing test coverage
- Add integration tests
- Test security features

#### 🔒 Security
- Report security issues responsibly
- Follow secure coding practices
- Review code for security vulnerabilities
- Update security documentation

### Code Style Guidelines

#### JavaScript/Node.js
```javascript
// Use ES6+ features
const express = require('express');
const router = express.Router();

// Use async/await for asynchronous operations
const getClients = async (req, res) => {
  try {
    const clients = await Client.findAll();
    res.json({ success: true, data: { clients } });
  } catch (error) {
    res.status(500).json({ success: false, error: { message: error.message } });
  }
};

// Use meaningful variable names
const authenticatedUser = req.user;
const clientList = await getClientsForUser(authenticatedUser.id);

// Add JSDoc comments for functions
/**
 * Retrieves all clients for a specific user
 * @param {string} userId - The user ID
 * @returns {Promise<Array>} Array of client objects
 */
async function getClientsForUser(userId) {
  // Implementation
}
```

#### Python
```python
# Use type hints
from typing import List, Dict, Optional
import asyncio

class BlackNETClient:
    """Educational botnet client for cybersecurity training."""

    def __init__(self, server_url: str, client_id: str) -> None:
        """Initialize the client.

        Args:
            server_url: URL of the C2 server
            client_id: Unique client identifier
        """
        self.server_url = server_url
        self.client_id = client_id
        self.encryption_key = self._generate_key()

    async def connect(self) -> bool:
        """Establish connection to C2 server.

        Returns:
            bool: True if connection successful, False otherwise
        """
        try:
            # Implementation
            return True
        except Exception as e:
            logger.error(f"Connection failed: {e}")
            return False

    def _generate_key(self) -> bytes:
        """Generate encryption key for secure communication."""
        # Implementation
        pass
```

#### SQL/Database
```sql
-- Use descriptive names for tables and columns
CREATE TABLE user_sessions (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    user_id UUID NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    token_hash VARCHAR(255) NOT NULL,
    ip_address INET NOT NULL,
    user_agent TEXT,
    expires_at TIMESTAMP NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Add appropriate indexes
CREATE INDEX idx_user_sessions_user_id ON user_sessions(user_id);
CREATE INDEX idx_user_sessions_token_hash ON user_sessions(token_hash);
CREATE INDEX idx_user_sessions_expires_at ON user_sessions(expires_at);

-- Use constraints for data integrity
ALTER TABLE user_sessions
    ADD CONSTRAINT chk_expires_at_future CHECK (expires_at > created_at);
```

### Commit Message Guidelines

**Format:**
```
type(scope): description

[optional body]

[optional footer]
```

**Types:**
- `feat`: New feature
- `fix`: Bug fix
- `docs`: Documentation changes
- `style`: Code style changes
- `refactor`: Code refactoring
- `test`: Adding tests
- `chore`: Maintenance tasks

**Examples:**
```
feat(auth): add multi-factor authentication support

fix(api): resolve memory leak in command processing

docs(api): update authentication endpoint documentation

test(database): add integration tests for user management

refactor(security): improve password hashing implementation
```

### Branch Naming Convention

```
feature/description-of-feature
fix/description-of-bug
docs/update-documentation
test/add-new-tests
refactor/improve-code-structure
```

**Examples:**
```
feature/add-jwt-authentication
fix/resolve-database-connection-leak
docs/update-api-documentation
test/add-user-authentication-tests
refactor/improve-error-handling
```

## 🔄 Pull Request Process

### Creating a Pull Request

1. **Update your branch** with latest changes:
   ```bash
   git fetch upstream
   git rebase upstream/main
   ```

2. **Run tests** to ensure everything works:
   ```bash
   npm test
   npm run test:security
   ```

3. **Update documentation** if needed:
   ```bash
   # Update relevant documentation files
   # Add examples for new features
   ```

4. **Push your changes**:
   ```bash
   git push origin feature/your-feature-name
   ```

5. **Create Pull Request**:
   - Go to your fork on GitHub
   - Click "New Pull Request"
   - Fill out the PR template
   - Reference any related issues

### Pull Request Template

**Title:** `feat: add multi-factor authentication support`

**Description:**
```
## Description
Brief description of the changes made.

## Related Issues
Fixes #123
Closes #456

## Changes Made
- Added MFA support to user authentication
- Updated database schema for MFA secrets
- Added API endpoints for MFA setup
- Updated frontend to handle MFA codes

## Testing
- [x] Unit tests added
- [x] Integration tests added
- [x] Manual testing completed
- [x] Security testing passed

## Screenshots
[If applicable, add screenshots]

## Checklist
- [x] Code follows project style guidelines
- [x] Tests added for new functionality
- [x] Documentation updated
- [x] Security considerations addressed
- [x] Educational value maintained
```

### Review Process

1. **Automated Checks**:
   - CI/CD pipeline runs
   - Tests are executed
   - Security scanning performed
   - Code quality checks

2. **Code Review**:
   - At least one maintainer reviews
   - Review focuses on:
     - Code quality and style
     - Security implications
     - Educational value
     - Documentation
     - Test coverage

3. **Approval and Merge**:
   - All checks must pass
   - At least one approval required
   - Squash and merge preferred
   - Delete branch after merge

## 🔄 Development Workflow

### Daily Development

1. **Morning**:
   ```bash
   # Update your branch
   git fetch upstream
   git rebase upstream/main

   # Start development environment
   make dev
   ```

2. **Development**:
   ```bash
   # Make changes
   # Write tests
   # Test functionality
   npm test
   ```

3. **Evening**:
   ```bash
   # Commit changes
   git add .
   git commit -m "feat: your feature description"

   # Push to your fork
   git push origin feature/your-feature-name
   ```

### Feature Development Workflow

```mermaid
graph TD
    A[Create Issue] --> B[Fork Repository]
    B --> C[Create Feature Branch]
    C --> D[Develop Feature]
    D --> E[Write Tests]
    E --> F[Run Tests]
    F --> G{Tests Pass?}
    G -->|No| H[Fix Issues]
    H --> F
    G -->|Yes| I[Update Documentation]
    I --> J[Create Pull Request]
    J --> K[Code Review]
    K --> L{Approved?}
    L -->|No| M[Address Feedback]
    M --> K
    L -->|Yes| N[Merge to Main]
    N --> O[Delete Branch]
```

## 🧪 Testing

### Test Categories

#### Unit Tests
```javascript
// Example unit test
const { expect } = require('chai');
const { validatePassword } = require('../src/utils/security');

describe('Password Validation', () => {
  it('should validate strong passwords', () => {
    const result = validatePassword('StrongPass123!');
    expect(result.isValid).to.be.true;
    expect(result.score).to.be.above(70);
  });

  it('should reject weak passwords', () => {
    const result = validatePassword('weak');
    expect(result.isValid).to.be.false;
    expect(result.errors).to.include('Password too short');
  });
});
```

#### Integration Tests
```javascript
// Example integration test
const request = require('supertest');
const app = require('../src/app');

describe('Authentication API', () => {
  it('should login successfully with valid credentials', async () => {
    const response = await request(app)
      .post('/api/auth/login')
      .send({
        username: 'testuser',
        password: 'testpass123'
      })
      .expect(200);

    expect(response.body.success).to.be.true;
    expect(response.body.token).to.exist;
  });
});
```

#### Security Tests
```javascript
// Example security test
const { expect } = require('chai');
const { testSQLInjection, testXSS } = require('../src/tests/security');

describe('Security Tests', () => {
  it('should prevent SQL injection attacks', async () => {
    const maliciousInput = "'; DROP TABLE users; --";
    const result = await testSQLInjection(maliciousInput);
    expect(result.vulnerable).to.be.false;
  });

  it('should prevent XSS attacks', async () => {
    const maliciousScript = '<script>alert("XSS")</script>';
    const result = await testXSS(maliciousScript);
    expect(result.sanitized).to.not.include('<script>');
  });
});
```

### Running Tests

```bash
# Run all tests
npm test

# Run specific test suites
npm run test:unit
npm run test:integration
npm run test:security

# Run tests with coverage
npm run test:coverage

# Run tests in watch mode
npm run test:watch

# Run specific test file
npm test -- tests/unit/auth.test.js
```

### Test Coverage Requirements

- **Unit Tests**: Minimum 80% coverage
- **Integration Tests**: All critical paths covered
- **Security Tests**: All security features tested
- **API Tests**: All endpoints tested

## 📚 Documentation

### Documentation Standards

#### README Files
- Clear project description
- Installation instructions
- Usage examples
- API documentation links
- Contributing guidelines

#### API Documentation
```javascript
/**
 * GET /api/clients
 * Retrieves all connected clients
 *
 * @param {string} status - Filter by client status (optional)
 * @param {number} page - Page number (default: 1)
 * @param {number} limit - Items per page (default: 50)
 * @returns {Object} Paginated list of clients
 *
 * @example
 * GET /api/clients?status=online&page=1&limit=10
 *
 * Response:
 * {
 *   "success": true,
 *   "data": {
 *     "clients": [...],
 *     "pagination": {
 *       "page": 1,
 *       "limit": 10,
 *       "total": 100,
 *       "pages": 10
 *     }
 *   }
 * }
 */
```

#### Code Comments
```javascript
// Bad comment
// This function does something
function processData(data) {
  // ... implementation
}

// Good comment
/**
 * Processes user data for analytics
 * @param {Object} data - Raw user data
 * @returns {Object} Processed analytics data
 */
function processUserAnalytics(data) {
  // Validate input data
  if (!data || typeof data !== 'object') {
    throw new Error('Invalid data provided');
  }

  // Extract relevant metrics
  const metrics = {
    totalUsers: data.users?.length || 0,
    activeUsers: data.users?.filter(u => u.active).length || 0,
    averageSessionTime: calculateAverage(data.sessions)
  };

  return metrics;
}
```

### Documentation Updates

When making changes, update relevant documentation:

1. **API Changes**: Update API documentation
2. **New Features**: Add usage examples
3. **Configuration**: Update configuration docs
4. **Security**: Update security guidelines
5. **Installation**: Update setup instructions

## 🔒 Security Considerations

### Security-First Development

#### Secure Coding Practices
```javascript
// ✅ Secure: Use parameterized queries
const user = await db.query(
  'SELECT * FROM users WHERE id = $1',
  [userId]
);

// ❌ Insecure: String concatenation
const user = await db.query(
  `SELECT * FROM users WHERE id = ${userId}`
);
```

#### Input Validation
```javascript
// ✅ Secure: Comprehensive validation
const { body, validationResult } = require('express-validator');

const validateUserInput = [
  body('username')
    .isAlphanumeric()
    .isLength({ min: 3, max: 50 })
    .trim()
    .escape(),
  body('email')
    .isEmail()
    .normalizeEmail(),
  body('password')
    .isLength({ min: 12 })
    .matches(/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])[A-Za-z\d@$!%*?&]/)
];

router.post('/register', validateUserInput, async (req, res) => {
  const errors = validationResult(req);
  if (!errors.isEmpty()) {
    return res.status(400).json({ errors: errors.array() });
  }
  // Process valid input
});
```

#### Authentication & Authorization
```javascript
// ✅ Secure: Proper JWT handling
const jwt = require('jsonwebtoken');

const generateToken = (payload) => {
  return jwt.sign(payload, process.env.JWT_SECRET, {
    algorithm: 'RS256',
    expiresIn: '1h',
    issuer: 'blacknet-v2',
    subject: payload.id
  });
};

const verifyToken = (token) => {
  try {
    return jwt.verify(token, process.env.JWT_PUBLIC_KEY, {
      algorithms: ['RS256'],
      issuer: 'blacknet-v2'
    });
  } catch (error) {
    throw new Error('Invalid token');
  }
};
```

### Security Testing

#### Automated Security Testing
```bash
# Run security tests
npm run test:security

# Vulnerability scanning
npm audit
npx snyk test

# Static Application Security Testing (SAST)
npx eslint --ext .js security-patterns.js

# Dynamic Application Security Testing (DAST)
npx owasp-zap
```

#### Security Checklist
- [ ] Input validation implemented
- [ ] SQL injection prevention
- [ ] XSS protection
- [ ] CSRF protection
- [ ] Authentication required
- [ ] Authorization checks
- [ ] Secure session management
- [ ] Password hashing
- [ ] Rate limiting
- [ ] Security headers
- [ ] Error handling (no info leakage)

### Responsible Disclosure

If you discover a security vulnerability:

1. **Do not** disclose publicly
2. **Email** security@blacknet-v2.org
3. **Provide** detailed reproduction steps
4. **Allow** time for fixes before disclosure
5. **Receive** credit for responsible disclosure

## 🎓 Educational Contributions

### Educational Content Guidelines

#### Learning Objectives
- Clear learning outcomes
- Progressive difficulty
- Practical examples
- Real-world relevance

#### Content Structure
```markdown
# Module: Topic Name

## Learning Objectives
- Objective 1
- Objective 2
- Objective 3

## Prerequisites
- Required knowledge
- Tools needed

## Theory
- Concept explanations
- Background information

## Practice
- Hands-on exercises
- Code examples
- Lab instructions

## Assessment
- Knowledge checks
- Practical tests
- Certification criteria

## Resources
- Additional reading
- Tools and software
- Community resources
```

#### Code Examples
```python
# Educational code should include:
# 1. Clear comments explaining each step
# 2. Error handling demonstrations
# 3. Security best practices
# 4. Real-world applicability

class EducationalBot:
    """Educational botnet client for learning purposes."""

    def __init__(self, server_url: str):
        """Initialize with educational safety measures."""
        self.server_url = server_url
        self.is_educational = True  # Safety flag
        self.allowed_commands = [
            'whoami', 'hostname', 'date', 'echo'
        ]

    def execute_command(self, command: str) -> str:
        """Execute only safe, educational commands."""
        if command not in self.allowed_commands:
            return "Command not allowed in educational mode"

        # Educational: Show command execution process
        print(f"Educational mode: Executing safe command: {command}")

        try:
            result = subprocess.run(
                command,
                shell=True,
                capture_output=True,
                text=True,
                timeout=30  # Safety timeout
            )
            return result.stdout
        except Exception as e:
            return f"Educational safety: {str(e)}"
```

### Educational Review Process

1. **Educational Value Assessment**
   - Does it teach cybersecurity concepts?
   - Is it safe for educational use?
   - Does it follow ethical guidelines?

2. **Technical Review**
   - Code quality and security
   - Documentation completeness
   - Testing coverage

3. **Ethical Review**
   - No malicious intent
   - Proper safety measures
   - Educational disclaimers

## 🌐 Community

### Communication Channels

- **GitHub Issues**: Bug reports and feature requests
- **GitHub Discussions**: General discussions and questions
- **Discord**: Real-time community chat
- **Forum**: In-depth discussions and tutorials

### Community Guidelines

1. **Be Respectful**: Treat all community members with respect
2. **Be Helpful**: Assist others when possible
3. **Stay On Topic**: Keep discussions relevant to the project
4. **Follow Code of Conduct**: Adhere to community standards
5. **Contribute Back**: Share knowledge and improvements

### Recognition

Contributors are recognized through:
- **Contributors List**: Added to project README
- **GitHub Contributors**: Visible on repository page
- **Release Notes**: Mentioned in changelog
- **Community Spotlights**: Featured in community updates

## 📋 Final Checklist

### Before Submitting
- [ ] Code follows project style guidelines
- [ ] Tests written and passing
- [ ] Documentation updated
- [ ] Security considerations addressed
- [ ] Educational value maintained
- [ ] No sensitive data committed
- [ ] Branch up to date with main
- [ ] Commit messages follow guidelines

### After Submitting
- [ ] Respond to review feedback promptly
- [ ] Address all requested changes
- [ ] Keep branch updated with main
- [ ] Be patient during review process

---

**Thank you for contributing to BlackNET v2!** 🎉

Your contributions help make cybersecurity education more accessible and effective. Together, we're building a safer digital world through education and responsible development.

**Questions?** Join our [community](https://community.blacknet-v2.org) or create an [issue](https://github.com/your-org/blacknet-v2/issues).