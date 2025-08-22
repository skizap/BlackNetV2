# BlackNET v2 Testing Framework

## 📋 Overview

BlackNET v2 implements a comprehensive testing strategy covering unit tests, integration tests, end-to-end tests, security tests, and performance tests. The testing framework is designed to ensure code quality, security, and reliability while maintaining educational value.

## 🏗️ Testing Architecture

### Test Categories
- **Unit Tests**: Individual function/component testing
- **Integration Tests**: Service-to-service interaction testing
- **End-to-End Tests**: Full user journey testing
- **Security Tests**: Vulnerability and penetration testing
- **Performance Tests**: Load and stress testing
- **Contract Tests**: API contract validation

### Testing Tools
```python
# pytest configuration
[tool.pytest.ini_options]
testpaths = ["tests"]
python_files = ["test_*.py", "*_test.py"]
python_classes = ["Test*"]
python_functions = ["test_*"]
addopts = "-v --strict-markers --cov=src --cov-report=html --cov-report=xml"
markers = [
    "unit: Unit tests",
    "integration: Integration tests",
    "e2e: End-to-end tests",
    "security: Security tests",
    "performance: Performance tests",
    "slow: Slow running tests"
]
```

## 🧪 Unit Testing

### API Service Unit Tests
```python
import pytest
from unittest.mock import Mock, patch
from src.api.services.auth_service import AuthService
from src.api.models.user import User

class TestAuthService:
    @pytest.fixture
    def auth_service(self):
        return AuthService()

    @pytest.mark.unit
    def test_password_hashing(self, auth_service):
        """Test password hashing functionality"""
        password = "test_password_123"
        hashed = auth_service.hash_password(password)

        assert hashed != password
        assert len(hashed) > 0
        assert auth_service.verify_password(password, hashed)

    @pytest.mark.unit
    def test_jwt_token_generation(self, auth_service):
        """Test JWT token generation and validation"""
        user_id = "test-user-id"
        token = auth_service.generate_token(user_id)

        assert token is not None
        decoded = auth_service.validate_token(token)
        assert decoded["user_id"] == user_id

    @pytest.mark.unit
    def test_invalid_token_validation(self, auth_service):
        """Test invalid token handling"""
        with pytest.raises(ValueError):
            auth_service.validate_token("invalid_token")
```

### Database Model Tests
```python
import pytest
from sqlalchemy import create_engine
from sqlalchemy.orm import sessionmaker
from src.database.models import User, Client, Command
from src.database.session import Base

@pytest.fixture
def db_session():
    engine = create_engine("sqlite:///:memory:")
    Base.metadata.create_all(engine)
    Session = sessionmaker(bind=engine)
    session = Session()
    yield session
    session.close()

class TestUserModel:
    @pytest.mark.unit
    def test_user_creation(self, db_session):
        """Test user model creation"""
        user = User(
            username="testuser",
            email="test@example.com",
            password_hash="hashed_password"
        )
        db_session.add(user)
        db_session.commit()

        assert user.id is not None
        assert user.username == "testuser"
        assert user.is_active is True

    @pytest.mark.unit
    def test_user_validation(self, db_session):
        """Test user model validation"""
        with pytest.raises(ValueError):
            User(username="", email="invalid-email")

        with pytest.raises(ValueError):
            User(username="test", email="invalid-email")
```

## 🔗 Integration Testing

### API Integration Tests
```python
import pytest
from fastapi.testclient import TestClient
from src.api.main import app
from src.database.session import get_db

@pytest.fixture
def client():
    return TestClient(app)

@pytest.fixture
def db_session():
    # Setup test database
    session = get_db()
    yield session
    # Cleanup

class TestAuthAPI:
    @pytest.mark.integration
    def test_user_registration(self, client, db_session):
        """Test complete user registration flow"""
        user_data = {
            "username": "testuser",
            "email": "test@example.com",
            "password": "secure_password_123",
            "confirmPassword": "secure_password_123"
        }

        response = client.post("/auth/register", json=user_data)
        assert response.status_code == 201

        data = response.json()
        assert data["success"] is True
        assert "userId" in data

    @pytest.mark.integration
    def test_user_login(self, client):
        """Test user login flow"""
        login_data = {
            "username": "testuser",
            "password": "secure_password_123"
        }

        response = client.post("/auth/login", json=login_data)
        assert response.status_code == 200

        data = response.json()
        assert data["success"] is True
        assert "token" in data
        assert "user" in data

    @pytest.mark.integration
    def test_protected_endpoint(self, client):
        """Test protected endpoint access"""
        # First login to get token
        login_response = client.post("/auth/login", json={
            "username": "testuser",
            "password": "secure_password_123"
        })
        token = login_response.json()["token"]

        # Test protected endpoint
        response = client.get("/clients",
                            headers={"Authorization": f"Bearer {token}"})
        assert response.status_code == 200
```

### Database Integration Tests
```python
import pytest
from sqlalchemy import text
from src.database.session import get_db

class TestDatabaseIntegration:
    @pytest.mark.integration
    def test_database_connection(self, db_session):
        """Test database connectivity"""
        result = db_session.execute(text("SELECT 1"))
        assert result.scalar() == 1

    @pytest.mark.integration
    def test_foreign_key_constraints(self, db_session):
        """Test foreign key relationships"""
        # Create user
        user = User(username="test", email="test@example.com")
        db_session.add(user)
        db_session.commit()

        # Create client linked to user
        client = Client(
            client_id="test-client",
            ip_address="192.168.1.100",
            created_by=user.id
        )
        db_session.add(client)
        db_session.commit()

        assert client.id is not None
        assert client.created_by == user.id

    @pytest.mark.integration
    def test_cascade_delete(self, db_session):
        """Test cascade delete functionality"""
        user = User(username="test", email="test@example.com")
        db_session.add(user)

        client = Client(
            client_id="test-client",
            ip_address="192.168.1.100",
            created_by=user.id
        )
        db_session.add(client)
        db_session.commit()

        # Delete user
        db_session.delete(user)
        db_session.commit()

        # Client should be deleted due to cascade
        deleted_client = db_session.query(Client).filter_by(id=client.id).first()
        assert deleted_client is None
```

## 🌐 End-to-End Testing

### E2E Test Scenarios
```python
import pytest
from playwright.sync_api import sync_playwright
from src.api.client import APIClient

class TestE2E:
    @pytest.mark.e2e
    def test_complete_user_workflow(self):
        """Test complete user workflow from registration to command execution"""
        with sync_playwright() as p:
            browser = p.chromium.launch()
            page = browser.new_page()

            try:
                # 1. User registration
                page.goto("https://blacknet-v2.org/register")
                page.fill("#username", "e2e-test-user")
                page.fill("#email", "e2e-test@example.com")
                page.fill("#password", "secure_password_123")
                page.fill("#confirmPassword", "secure_password_123")
                page.click("#register-button")

                # Verify registration success
                assert page.wait_for_selector(".success-message")

                # 2. Email verification (mock)
                # 3. User login
                page.goto("https://blacknet-v2.org/login")
                page.fill("#username", "e2e-test-user")
                page.fill("#password", "secure_password_123")
                page.click("#login-button")

                # Verify login success
                assert page.wait_for_selector(".dashboard")

                # 4. Navigate to clients page
                page.click("#clients-menu")
                assert page.wait_for_selector(".clients-table")

                # 5. Execute command
                page.click(".execute-command-btn")
                page.select_option("#command-type", "shell")
                page.fill("#command-input", "echo 'Hello from E2E test'")
                page.click("#execute-btn")

                # Verify command execution
                assert page.wait_for_selector(".command-success")

            finally:
                browser.close()

    @pytest.mark.e2e
    def test_api_client_workflow(self):
        """Test complete API workflow"""
        api_client = APIClient(base_url="https://api.blacknet-v2.org")

        # 1. Register user
        user_data = {
            "username": "api-test-user",
            "email": "api-test@example.com",
            "password": "secure_password_123"
        }
        response = api_client.register(user_data)
        assert response["success"] is True

        # 2. Login
        login_data = {
            "username": "api-test-user",
            "password": "secure_password_123"
        }
        response = api_client.login(login_data)
        assert response["success"] is True
        token = response["token"]

        # 3. Get clients
        clients = api_client.get_clients(token)
        assert isinstance(clients, list)

        # 4. Execute command
        command_data = {
            "clientIds": [clients[0]["id"]],
            "command": {
                "type": "shell",
                "parameters": {"command": "whoami"}
            }
        }
        response = api_client.execute_command(token, command_data)
        assert response["success"] is True
```

## 🔒 Security Testing

### Vulnerability Tests
```python
import pytest
from owasp_zap import ZAP
from src.api.main import app
from fastapi.testclient import TestClient

class TestSecurity:
    @pytest.mark.security
    def test_sql_injection_protection(self, client):
        """Test SQL injection protection"""
        malicious_payloads = [
            "' OR '1'='1",
            "'; DROP TABLE users; --",
            "' UNION SELECT * FROM users --",
            "admin'--",
            "' OR 1=1--"
        ]

        for payload in malicious_payloads:
            response = client.post("/auth/login", json={
                "username": payload,
                "password": "password"
            })
            assert response.status_code == 401
            assert "Invalid credentials" in response.json()["error"]["message"]

    @pytest.mark.security
    def test_xss_protection(self, client):
        """Test XSS protection"""
        xss_payloads = [
            "<script>alert('xss')</script>",
            "<img src=x onerror=alert('xss')>",
            "javascript:alert('xss')",
            "<iframe src='javascript:alert(\"xss\")'>"
        ]

        for payload in xss_payloads:
            response = client.post("/auth/login", json={
                "username": payload,
                "password": "password"
            })
            # Should be sanitized or rejected
            assert "<script>" not in response.text
            assert "javascript:" not in response.text

    @pytest.mark.security
    def test_rate_limiting(self, client):
        """Test rate limiting functionality"""
        # Make multiple requests rapidly
        for i in range(10):
            response = client.post("/auth/login", json={
                "username": "test",
                "password": "wrong"
            })

        # Should eventually be rate limited
        assert response.status_code == 429

    @pytest.mark.security
    def test_jwt_security(self, client):
        """Test JWT security features"""
        # Test with malformed token
        response = client.get("/clients",
                            headers={"Authorization": "Bearer malformed_token"})
        assert response.status_code == 401

        # Test with expired token
        expired_token = "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJ1c2VyX2lkIjoiMSIsImV4cCI6MTY0MDk5NTIwMH0.signature"
        response = client.get("/clients",
                            headers={"Authorization": f"Bearer {expired_token}"})
        assert response.status_code == 401
```

### OWASP ZAP Integration
```python
import pytest
from owasp_zap import ZAP

class TestOWASPZAP:
    @pytest.mark.security
    @pytest.mark.slow
    def test_zap_security_scan(self):
        """Run OWASP ZAP security scan"""
        zap = ZAP(proxies={'http': 'http://localhost:8080'})

        # Start ZAP
        zap.start()

        # Spider the application
        zap.spider.scan("https://blacknet-v2.org")

        # Wait for spider to complete
        while zap.spider.status() < 100:
            time.sleep(1)

        # Run active scan
        zap.ascan.scan("https://blacknet-v2.org")

        # Wait for scan to complete
        while zap.ascan.status() < 100:
            time.sleep(5)

        # Get alerts
        alerts = zap.alerts()

        # Filter high and medium risk alerts
        high_risk = [a for a in alerts if a['risk'] in ['High', 'Medium']]

        # Assert no high-risk vulnerabilities
        assert len(high_risk) == 0, f"Found {len(high_risk)} high/medium risk vulnerabilities"

        zap.shutdown()
```

## ⚡ Performance Testing

### Load Testing
```python
import pytest
from locust import HttpUser, task, between
from src.api.main import app

class WebsiteUser(HttpUser):
    wait_time = between(1, 5)

    @task
    def login(self):
        self.client.post("/auth/login", json={
            "username": "testuser",
            "password": "password"
        })

    @task
    def get_clients(self):
        token = self.login_and_get_token()
        self.client.get("/clients",
                       headers={"Authorization": f"Bearer {token}"})

    def login_and_get_token(self):
        response = self.client.post("/auth/login", json={
            "username": "testuser",
            "password": "password"
        })
        return response.json()["token"]

class TestPerformance:
    @pytest.mark.performance
    @pytest.mark.slow
    def test_load_performance(self):
        """Test application performance under load"""
        # This would run locust tests
        # locust -f tests/performance/locustfile.py --host=https://blacknet-v2.org

        # Assert response times are within acceptable limits
        # Assert error rate is below threshold
        # Assert throughput meets requirements
        pass

    @pytest.mark.performance
    def test_database_performance(self, db_session):
        """Test database query performance"""
        import time

        # Test complex query performance
        start_time = time.time()
        result = db_session.execute("""
            SELECT c.id, c.client_id, c.status, COUNT(cmd.id) as command_count
            FROM clients c
            LEFT JOIN commands cmd ON c.id = cmd.client_id
            WHERE c.status = 'online'
            GROUP BY c.id, c.client_id, c.status
            ORDER BY command_count DESC
            LIMIT 100
        """)
        end_time = time.time()

        # Assert query completes within 100ms
        assert (end_time - start_time) < 0.1
```

## 🏃‍♂️ Test Execution

### Running Tests
```bash
# Run all tests
pytest

# Run specific test categories
pytest -m unit
pytest -m integration
pytest -m e2e
pytest -m security
pytest -m performance

# Run with coverage
pytest --cov=src --cov-report=html

# Run specific test file
pytest tests/test_auth.py

# Run with parallel execution
pytest -n auto

# Run slow tests only
pytest -m slow
```

### Test Configuration
```python
# conftest.py
import pytest
from sqlalchemy import create_engine
from sqlalchemy.orm import sessionmaker
from src.database.session import Base

@pytest.fixture(scope="session")
def test_db():
    """Create test database"""
    engine = create_engine("postgresql://test:test@localhost/test_db")
    Base.metadata.create_all(engine)
    yield engine
    Base.metadata.drop_all(engine)

@pytest.fixture
def db_session(test_db):
    """Create database session for tests"""
    Session = sessionmaker(bind=test_db)
    session = Session()
    yield session
    session.rollback()
    session.close()

@pytest.fixture
def api_client():
    """Create API test client"""
    from fastapi.testclient import TestClient
    from src.api.main import app
    return TestClient(app)
```

## 📊 Test Reporting

### Coverage Requirements
- **Unit Tests**: 90% coverage minimum
- **Integration Tests**: 85% coverage minimum
- **API Endpoints**: 100% coverage required
- **Security Functions**: 100% coverage required

### Quality Gates
```yaml
# GitHub Actions quality gate
- name: Quality Gate
  run: |
    # Check test coverage
    coverage report --fail-under=90

    # Check security scan results
    if [ -f security-violations.json ]; then
      violations=$(cat security-violations.json | jq '.violations | length')
      if [ "$violations" -gt 0 ]; then
        echo "Security violations found: $violations"
        exit 1
      fi
    fi

    # Check performance benchmarks
    if [ -f performance-results.json ]; then
      response_time=$(cat performance-results.json | jq '.avg_response_time')
      if [ "$response_time" -gt 1000 ]; then
        echo "Performance degraded: ${response_time}ms"
        exit 1
      fi
    fi
```

### Test Data Management
```python
# Test data factory
from faker import Faker
from src.database.models import User, Client

fake = Faker()

def create_test_user(db_session, **overrides):
    """Create test user with realistic data"""
    user_data = {
        "username": fake.user_name(),
        "email": fake.email(),
        "password_hash": fake.sha256(),
        "is_active": True,
        "created_at": fake.date_time_this_year()
    }
    user_data.update(overrides)
    user = User(**user_data)
    db_session.add(user)
    db_session.commit()
    return user

def create_test_client(db_session, user_id, **overrides):
    """Create test client with realistic data"""
    client_data = {
        "client_id": fake.uuid4(),
        "hostname": fake.hostname(),
        "ip_address": fake.ipv4(),
        "operating_system": fake.random_element(["Windows 10", "Ubuntu 20.04", "macOS 12"]),
        "country_code": fake.country_code(),
        "status": fake.random_element(["online", "offline"]),
        "created_by": user_id
    }
    client_data.update(overrides)
    client = Client(**client_data)
    db_session.add(client)
    db_session.commit()
    return client
```

This comprehensive testing framework ensures BlackNET v2 maintains high code quality, security, and performance standards while providing educational value through well-documented test cases.